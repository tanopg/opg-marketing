<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

/** Thông báo trong hệ thống (bảng notifications) — User::notifications() trỏ về đây */
class Notification extends DatabaseNotification {}
