<?php
return ['max_attempts'=>max(1,(int)env('MAX_VERIFY_ATTEMPTS',30)),'window_seconds'=>max(1,(int)env('VERIFY_RATE_WINDOW_SECONDS',60))];
