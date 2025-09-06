<?php
// Function to log debug information
function logDebug($message) {
    $logFile = 'debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND);
}

// Function to make API call with exponential backoff
function makeApiCall($url, $data, $maxRetries = 5, $initialDelay = 2) {
    logDebug("Attempting API call to: $url");
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Set timeout to 30 seconds

    $attempt = 0;
    while ($attempt < $maxRetries) {
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        if ($curlError) {
            logDebug("cURL Error: $curlError");
            curl_close($ch);
            return ['error' => "cURL Error: $curlError"];
        }

        if ($httpCode === 200) {
            logDebug("API Success: $response");
            curl_close($ch);
            return json_decode($response, true);
        } elseif ($httpCode === 429) {
            $attempt++;
            logDebug("429 Quota Exceeded, Attempt $attempt/$maxRetries");
            if ($attempt >= $maxRetries) {
                curl_close($ch);
                logDebug("Max retries reached. Quota exceeded.");
                return ['error' => 'Max retries reached. Quota exceeded. Please wait a few minutes or check your API quota at https://console.cloud.google.com/iam-admin/quotas.'];
            }
            $delay = $initialDelay * pow(2, $attempt - 1);
            logDebug("Waiting $delay seconds before retry");
            sleep($delay);
        } else {
            logDebug("API Error: HTTP $httpCode - $response");
            curl_close($ch);
            return ['error' => "API Error: HTTP $httpCode - $response"];
        }
    }
    curl_close($ch);
    logDebug("Unexpected error occurred");
    return ['error' => 'Unexpected error occurred.'];
}

// Local fallback response for basic prompts
function getFallbackResponse($prompt) {
    $prompt = strtolower(trim($prompt));
    if (strpos($prompt, 'joke') !== false) {
        return "Why did the scarecrow become a motivational speaker? Because he was outstanding in his field!";
    } elseif (strpos($prompt, 'hello') !== false || strpos($prompt, 'hi') !== false) {
        return "Hey there! I'm your friendly AI chatbot. Ask me anything!";
    } else {
        return "Sorry, I can't connect to the AI service right now due to quota limits. Try asking something simple, like 'Tell me a joke!' or check your API quota.";
    }
}

// Handle API request if it's a POST from AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['prompt'])) {
    logDebug("Received POST request with prompt: " . $_POST['prompt']);
    $apiKey = 'AIzaSyCy--QSipI6RZzHm9Cn27FWAJCOjmmMxvk'; // Your new API key
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=' . $apiKey;

    $data = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $_POST['prompt']]
                ]
            ]
        ]
    ];

    $response = makeApiCall($url, $data);
    if (isset($response['error'])) {
        logDebug("API call failed: " . $response['error']);
        echo json_encode(['response' => $response['error'] . ' (Fallback: ' . getFallbackResponse($_POST['prompt']) . ')']);
    } else {
        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? 'Sorry, no response.';
        logDebug("API response: $text");
        echo json_encode(['response' => $text]);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ChatGPT Clone</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
            color: #fff;
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            overflow: hidden;
        }
        #chat-container {
            width: 100%;
            max-width: 800px;
            height: 90vh;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            box-shadow: 0 0 20px rgba(0, 255, 255, 0.2);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: glow 2s infinite alternate;
        }
        @keyframes glow {
            from { box-shadow: 0 0 10px rgba(0, 255, 255, 0.1); }
            to { box-shadow: 0 0 30px rgba(0, 255, 255, 0.5); }
        }
        #chat-header {
            background: linear-gradient(90deg, #00c6ff, #0072ff);
            padding: 15px;
            text-align: center;
            font-size: 24px;
            font-weight: bold;
            border-top-left-radius: 20px;
            border-top-right-radius: 20px;
        }
        #chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }
        .message {
            max-width: 70%;
            margin-bottom: 15px;
            padding: 12px 18px;
            border-radius: 20px;
            animation: fadeIn 0.5s ease-in;
            word-wrap: break-word;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .user-message {
            align-self: flex-end;
            background: linear-gradient(135deg, #00b4db, #0083b0);
            color: #fff;
        }
        .bot-message {
            align-self: flex-start;
            background: linear-gradient(135deg, #56ab2f, #a8e063);
            color: #fff;
        }
        .error-message {
            align-self: flex-start;
            background: linear-gradient(135deg, #ff0000, #ff5555);
            color: #fff;
        }
        #chat-input {
            display: flex;
            padding: 15px;
            background: rgba(0, 0, 0, 0.3);
            border-bottom-left-radius: 20px;
            border-bottom-right-radius: 20px;
        }
        #prompt {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 30px;
            background: rgba(255, 255, 255, 0.2);
            color: #fff;
            font-size: 16px;
            outline: none;
        }
        #prompt::placeholder {
            color: rgba(255, 255, 255, 0.7);
        }
        #send-btn {
            background: linear-gradient(90deg, #ff7e5f, #feb47b);
            border: none;
            color: #fff;
            padding: 12px 20px;
            margin-left: 10px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 16px;
            transition: transform 0.3s;
        }
        #send-btn:hover {
            transform: scale(1.05);
        }
        #chat-messages::-webkit-scrollbar {
            width: 8px;
        }
        #chat-messages::-webkit-scrollbar-thumb {
            background: #00c6ff;
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <div id="chat-container">
        <div id="chat-header">ChatGPT Clone</div>
        <div id="chat-messages"></div>
        <div id="chat-input">
            <input type="text" id="prompt" placeholder="Type your message...">
            <button id="send-btn">Send</button>
        </div>
    </div>

    <script>
        const chatMessages = document.getElementById('chat-messages');
        const promptInput = document.getElementById('prompt');
        const sendBtn = document.getElementById('send-btn');

        function addMessage(text, isUser, isError = false) {
            const message = document.createElement('div');
            message.classList.add('message');
            message.classList.add(isUser ? 'user-message' : (isError ? 'error-message' : 'bot-message'));
            message.textContent = text;
            chatMessages.appendChild(message);
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }

        async function sendPrompt() {
            const prompt = promptInput.value.trim();
            if (!prompt) return;

            addMessage(prompt, true);
            promptInput.value = '';

            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ prompt: prompt })
                });

                if (!response.ok) {
                    addMessage('Server Error: Could not process request. Check debug.log for details.', false, true);
                    return;
                }

                const data = await response.json();
                if (data.response.includes('Quota exceeded') || data.response.includes('Error')) {
                    addMessage(data.response, false, true);
                } else {
                    addMessage(data.response, false);
                }
            } catch (error) {
                addMessage('Error: Could not connect to the server. Check your internet connection and server setup.', false, true);
                console.error('Fetch Error:', error);
            }
        }

        sendBtn.addEventListener('click', sendPrompt);
        promptInput.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') sendPrompt();
        });
    </script>
</body>
</html>
