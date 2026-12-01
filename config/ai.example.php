<?php
/* AI chat assistant settings (Groq).
 *
 * 1) Copy this file to  config/ai.local.php  and paste your key.
 * 2) Get a free key at https://console.groq.com/keys
 * 3) Run database/migrations/001_ai_chat.sql once if your database was created before the chatbot existed.
 *
 * ai.local.php must never be shared or uploaded to GitHub (it is in .gitignore). This folder is closed to browsers.
 * You can also set the environment variable SPENDWISE_GROQ_KEY instead of using a file.
 */
return [
    'api_key'       => 'gsk_your_key_here',
    'model'         => 'openai/gpt-oss-120b',   // any Groq model that supports tool calling
    'base_url'      => 'https://api.groq.com/openai/v1',   // any OpenAI-compatible endpoint works (OpenRouter, a local Ollama...)
    'daily_limit'   => 30,                           // messages per user per day
];
