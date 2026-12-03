
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

fwrite(STDOUT, 'Enter a password to hash: ');
$password = fgets(STDIN);

if ($password === false || rtrim($password, "\r\n") === '') {
    fwrite(STDERR, "A non-empty password is required.\n");
    exit(1);
}

echo password_hash(rtrim($password, "\r\n"), PASSWORD_DEFAULT), PHP_EOL;
?>
