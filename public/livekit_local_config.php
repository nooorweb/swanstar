<?php
/**
 * LiveKit credentials for Swan Star. Prefer environment variables.
 * Never commit real keys.
 */
return [
    'url' => getenv('LIVEKIT_URL') ?: 'wss://livekit.swanstarvoice.online',
    'api_key' => getenv('LIVEKIT_API_KEY') ?: '<CHANGE_ME>',
    'api_secret' => getenv('LIVEKIT_API_SECRET') ?: '<CHANGE_ME>',
];
