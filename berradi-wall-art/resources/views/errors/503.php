<?php
// v3.2: the owner's own maintenance message (Paramètres → SEO & maintenance), in the visitor's language
$custom = '';
try {
    $custom = trim((string) setting(locale() === 'ar' && trim((string) setting('maintenance_message_ar', '')) !== '' ? 'maintenance_message_ar' : 'maintenance_message', ''));
} catch (\Throwable) {
    $custom = '';
}
$this->layout('errors/layout', [
    'code' => 503,
    'title' => __('errors.503_title'),
    'text' => $custom !== '' ? $custom : __('errors.503_text'),
    'exception' => $exception ?? null,
]);
