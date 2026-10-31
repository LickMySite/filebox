<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= $status ?> | Filebox</title></head>
<body>
    <h1><?= $status ?></h1>
    <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
    <a href="<?= $url ?>">Return to your library</a>
</body>
</html>
