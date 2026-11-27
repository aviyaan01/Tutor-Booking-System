<?php
/**
 * Application configuration for TutorConnect.
 */

return [
    'app_name' => 'TutorConnect',
    'env' => 'development',
    // Slot duration in minutes used to split weekly availability into bookable slots.
    'slot_minutes' => 60,
    // Upload settings for tutor profile photos.
    'upload_dir' => dirname(__DIR__) . '/public/uploads',
    'max_upload_bytes' => 2 * 1024 * 1024, // 2 MB
    'log_file' => dirname(__DIR__) . '/storage/logs/app.log',
];
