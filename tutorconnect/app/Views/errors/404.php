<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>404 Not Found | <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container text-center py-5">
    <h1 class="display-3 fw-bold text-primary mb-2">404</h1>
    <h2 class="h4 fw-semibold mb-3">Page Not Found</h2>
    <p class="text-muted mb-4">The page you are looking for does not exist or may have moved.</p>
    <div class="d-flex justify-content-center gap-2">
        <a href="<?= e(url()) ?>" class="btn btn-primary">Back to Home</a>
        <a href="<?= e(url('tutors')) ?>" class="btn btn-outline-primary">Browse Tutors</a>
    </div>
</div>
</body>
</html>
