<?php

return [
    'url' => env('ADAPTION_RESPONSES_URL', 'https://api.prod.adaptionlabs.ai/api/v1/responses'),
    'token' => env('ADAPTION_API_KEY'),
    'model' => env('ADAPTION_MODEL_ID'),
    'local_model' => env('ADAPTION_LOCAL_MODEL_ID'),
];
