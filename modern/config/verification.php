<?php
return [
    'max_attempts'=>max(1,(int)env('MAX_VERIFY_ATTEMPTS',30)),
    'window_seconds'=>max(1,(int)env('VERIFY_RATE_WINDOW_SECONDS',60)),
    'max_api_attempts'=>max(1,(int)env('MAX_API_ATTEMPTS',60)),
    'api_window_seconds'=>max(1,(int)env('API_RATE_WINDOW_SECONDS',60)),
    'max_upload_bytes'=>max(1,(int)env('MAX_UPLOAD_BYTES',10*1024*1024)),
    'api_token'=>env('VERIF_API_TOKEN',''),
    'actor_key'=>env('VERIF_API_SYSTEM_ACTOR_KEY',''),
    'secret'=>env('APP_SECRET_KEY',''),
    'upload_dir'=>env('APP_UPLOAD_DIR',rtrim(env('APP_STORAGE_PATH',dirname(base_path()).'/storage'),'/').'/uploads'),
    'avatar_dir'=>env('APP_AVATAR_DIR',rtrim(env('APP_PUBLIC_PATH',dirname(base_path()).'/public'),'/').'/assets/avatars'),
    'legacy_public_dir'=>env('APP_PUBLIC_PATH',dirname(base_path()).'/public'),
];
