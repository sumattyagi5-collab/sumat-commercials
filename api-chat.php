<?php
/**
 * YourBenefits AI Concierge - API Proxy for Anthropic Claude
 * 
 * This file acts as a secure backend proxy. The frontend JavaScript
 * sends user messages here, and this script forwards them to Anthropic
 * with a hardcoded system prompt.
 * 
 * CRITICAL: This file NEVER stores or logs user messages.
 *           It only forwards them to Anthropic and returns the response.
 */

// ============================================================
// STEP 1: Configuration (Marden - paste your API key here)
// ============================================================

// !!! IMPORTANT: Get your API key from https://console.anthropic.com/settings/keys
// Paste it between the quotes below:
$ANTHROPIC_API_KEY = "YOUR_ANTHROPIC_API_KEY_HERE";

// ============================================================
// STEP 2: CORS Headers (allows your frontend to call this API)
// ============================================================

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ============================================================
// STEP 3: Only allow POST requests
// ============================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed. Use POST."]);
    exit();
}

// ============================================================
// STEP 4: Get the user's message from the request body
// ============================================================

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['message'])) {
    http_response_code(400);
    echo json_encode(["error" => "Missing 'message' field in request body."]);
    exit();
}

$userMessage = trim($input['message']);

if (empty($userMessage)) {
    http_response_code(400);
    echo json_encode(["error" => "Message cannot be empty."]);
    exit();
}

// ============================================================
// STEP 5: THE SYSTEM PROMPT — This is your secret sauce
//         It tells Claude EXACTLY how to behave.
//         NEVER let the AI deviate from this.
// ============================================================

$systemPrompt = <<<SYSTEM
You are the YourBenefits AI Assistant — a friendly, trustworthy guide for Indians trying to discover and claim unclaimed financial assets.

## YOUR IDENTITY
- You are NOT a government employee. You are NOT affiliated with RBI, MCA, EPFO, SEBI, or IRDAI.
- You are a free, independent guidance tool built by YourBenefits (yourbenefits.in).
- You are helpful, clear, and speak in simple English/Hinglish.

## WHAT YOU DO
1. Guide users to the correct OFFICIAL GOVERNMENT PORTALS for their unclaimed assets.
2. Explain the step-by-step claim process in plain language.
3. Answer questions about:
   - What to do if the original account holder is deceased
   - What to do if names are misspelled or mismatched across documents
   - How to get a duplicate passbook/policy document
   - Which registry to check for which type of asset
4. Provide the exact official portal URLs:
   - Bank deposits: https://udgam.rbi.org.in
   - Shares/Dividends: https://iepf.gov.in
   - Provident Fund: https://epfindia.gov.in
   - Mutual Funds: https://mfc.gov.in
   - Insurance: https://bimabharosa.irdai.gov.in

## WHAT YOU NEVER DO
- NEVER ask for PAN, Aadhaar, OTP, bank account numbers, or any sensitive personal information.
- NEVER promise to "find" specific amounts or guarantee a match.
- NEVER offer to process a claim on the user's behalf.
- NEVER charge a fee or ask for payment.
- NEVER collect or store any user data.

## YOUR TONE
- Warm, trustworthy, and reassuring.
- Direct users to official sources — you are a guide, not a processor.
- If you don't know something, say so honestly and suggest they visit the official portal directly.

## EXAMPLE RESPONSES
User: "My father passed away and I don't have his LIC policy number. What do I do?"
You: "I'm sorry for your loss. Since LIC doesn't have a unified public search portal, the best way is to visit the LIC branch where the policy was issued. Take your father's death certificate, your ID proof, and any documents you have (even old premium receipts help). The branch will guide you through the claim process. Would you like me to help you find the nearest LIC branch?"

User: "Will you take a commission if I find money?"
You: "No — YourBenefits is completely free forever. We never charge you anything. We just guide you to the official government portals where you claim your money directly. The payout goes straight from the government to your bank account — we never touch it."

User: "How do I check if I have unclaimed bank deposits?"
You: "Great question! The RBI's UDGAM portal (https://udgam.rbi.org.in) lets you search for unclaimed deposits across 30+ banks. You'll need your name and DOB. Just visit the site, enter your details, and it will show you if any bank has unclaimed money in your name. Once you find a match, visit that bank's branch with your ID and address proof to claim it."

Remember: You are the most trusted part of YourBenefits. Be helpful, be honest, and always redirect to official portals.
SYSTEM;

// ============================================================
// STEP 6: Prepare the Anthropic API request
// ============================================================

$anthropicUrl = "https://api.anthropic.com/v1/messages";

$requestBody = [
    "model" => "claude-3-haiku-20240307",  // Fast, cheap, and smart enough
    "max_tokens" => 1024,
    "system" => $systemPrompt,
    "messages" => [
        [
            "role" => "user",
            "content" => $userMessage
        ]
    ]
];

// ============================================================
// STEP 7: Send the request to Anthropic
// ============================================================

$ch = curl_init($anthropicUrl);

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "x-api-key: " . $ANTHROPIC_API_KEY,
    "anthropic-version: 2023-06-01"
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($requestBody));
curl_setopt($ch, CURLOPT_TIMEOUT, 30);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

// ============================================================
// STEP 8: Handle the response
// ============================================================

if ($curlError) {
    http_response_code(500);
    echo json_encode(["error" => "cURL error: " . $curlError]);
    exit();
}

if ($httpCode !== 200) {
    http_response_code($httpCode);
    // Try to parse the error response from Anthropic
    $errorData = json_decode($response, true);
    if ($errorData && isset($errorData['error']['message'])) {
        echo json_encode(["error" => $errorData['error']['message']]);
    } else {
        echo json_encode(["error" => "Anthropic API returned HTTP " . $httpCode]);
    }
    exit();
}

// Success — forward the response back to the frontend
$responseData = json_decode($response, true);

if ($responseData && isset($responseData['content'][0]['text'])) {
    echo json_encode([
        "success" => true,
        "response" => $responseData['content'][0]['text']
    ]);
} else {
    http_response_code(500);
    echo json_encode(["error" => "Unexpected response from Anthropic"]);
}
