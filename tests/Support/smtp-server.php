<?php

/**
 * A mail server for tests, which takes one connection. It prints its port, then writes what the app sends to the given file, marking each
 * line as "plain" or "encrypted".
 *
 * Usage: php smtp-server.php <behaviour> <transcript> [<certificate>]
 */
[, $behaviour, $transcript] = $argv;
$context = stream_context_create(['ssl' => ['local_cert' => $argv[3] ?? null]]);
$server = stream_socket_server('tcp://0.0.0.0:0', $errorCode, $errorMessage, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";

$connection = @stream_socket_accept($server, 20);

if ($connection === false) {
    exit;
}

$isEncrypted = false;
$encrypt = function () use ($connection, &$isEncrypted): void {
    if (! @stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        exit;
    }

    $isEncrypted = true;
};
$reply = function (string $line) use ($connection, $behaviour): void {
    if ($behaviour === 'slow') {
        usleep(400_000);
    }

    @fwrite($connection, $line."\r\n");
};

if ($behaviour === 'silent') {
    sleep(15);
    exit;
}

if ($behaviour === 'encrypted') {
    $encrypt();
}

$reply('220 ready');
$isReadingEmail = false;

while (($line = @fgets($connection)) !== false) {
    $line = rtrim($line);
    file_put_contents($transcript, ($isEncrypted ? 'encrypted' : 'plain').": {$line}\n", FILE_APPEND);

    if ($isReadingEmail) {
        if ($line === '.') {
            $isReadingEmail = false;
            $reply('250 accepted');
        }

        continue;
    }

    $command = strtoupper(strtok($line, ' '));

    if ($command === 'EHLO') {
        $offersStartTls = $behaviour === 'starttls' && ! $isEncrypted;
        $reply($offersStartTls ? "250-hello\r\n250 STARTTLS" : "250-hello\r\n250 AUTH PLAIN");
    } elseif ($command === 'STARTTLS') {
        $reply('220 go ahead');
        $encrypt();
    } elseif ($command === 'AUTH') {
        $reply($behaviour === 'rejects-password' ? '535 authentication failed' : '235 welcome');
    } elseif ($command === 'MAIL' && $behaviour === 'rejects-sender') {
        $reply('550 sender not allowed');
    } elseif ($command === 'DATA') {
        $isReadingEmail = true;
        $reply('354 go ahead');
    } elseif ($command === 'QUIT') {
        $reply('221 bye');
        exit;
    } else {
        $reply('250 ok');
    }
}
