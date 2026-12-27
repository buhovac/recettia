<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'openrouter' => [
        // Seconds before a model call is abandoned. `?:` so an empty line still falls back.
        'timeout' => (int) (env('AI_TIMEOUT_SECONDS') ?: 60),
        // Every model call is blocked once the recorded spend reaches this cap.
        // An empty line means 0.50, only an explicit 0 disables the guard.
        'budget_usd' => is_numeric(env('AI_BUDGET_USD')) ? (float) env('AI_BUDGET_USD') : 0.50,
        // AI calls per user per month, by tier (D-005). An empty line means 20 (Free) or 200 (Pro), 0 means none.
        'quota_monthly' => is_numeric(env('AI_QUOTA_MONTHLY')) ? (int) env('AI_QUOTA_MONTHLY') : 20,
        'quota_monthly_pro' => is_numeric(env('AI_QUOTA_MONTHLY_PRO')) ? (int) env('AI_QUOTA_MONTHLY_PRO') : 200,
    ],

    // Fallback only: the setting saved on /admin/ai-provider wins. Anything but `fake` means real.
    'ai_provider' => [
        'mode' => env('AI_PROVIDER', 'real'),
        'fake_scenario' => env('AI_FAKE_SCENARIO'),
    ],

];
