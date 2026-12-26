<?php

namespace App\Support\Platform;

/** Việc nền phải nhường vì xô gọi API sàn đầy / đang nghỉ 429 (ApiGate) — vòng lặp dừng, lượt sau làm tiếp */
class RateLimited extends \RuntimeException {}
