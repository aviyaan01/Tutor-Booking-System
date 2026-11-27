<?php
use App\Core\Csrf;
$title = ($pageTitle ?? 'TutorConnect') . ' | TutorConnect';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(Csrf::token()) ?>">
    <meta name="base-url" content="<?= e(rtrim(url(), '/')) ?>">
    <title><?= e($title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 bg-light">
<!-- Global Fetch loading spinner overlay -->
<div id="globalSpinner" class="tc-spinner-overlay d-none" role="status" aria-live="polite" aria-label="Loading">
    <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" aria-hidden="true"></div>
    <span class="visually-hidden">Loading...</span>
</div>
