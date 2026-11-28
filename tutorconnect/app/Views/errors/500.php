<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Server Error | <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
<div class="container text-center py-5">
    <h1 class="display-3 fw-bold text-danger mb-2">500</h1>
    <h2 class="h4 fw-semibold mb-3">Something went wrong, please try again.</h2>
    <p class="text-muted mb-4">Our team has logged the issue. Please try your request again shortly.</p>
    <a href="<?= e(url()) ?>" class="btn btn-primary">Return Home</a>
</div>
</body>
</html>
