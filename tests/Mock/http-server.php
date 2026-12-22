<?php

$tls = isset($argv[1]);
// Minimal HTTP server for the tests of the HTTP clients. Listens on a free port of 127.0.0.1, prints the port
// and serves one connection at a time. Exits after 30 seconds without a connection.
// usage: php http-server.php [file with a certificate and its private key (PEM), enables TLS]
$context = stream_context_create($tls ? ['ssl' => ['local_cert' => $argv[1]]] : []);
$server = stream_socket_server(($tls ? 'ssl' : 'tcp').'://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (false === $server) {
    fwrite(STDERR, $error);

    exit(1);
}
echo substr((string) strrchr(stream_socket_get_name($server, false), ':'), 1), "\n";

$idleSince = time();
while (time() - $idleSince < 30) {
    $connection = @stream_socket_accept($server, 1);
    if (false === $connection) {
        continue;
    }
    $idleSince = time();
    stream_set_timeout($connection, 5);

    $requestLine = explode(' ', trim((string) fgets($connection)));
    $headers = [];
    while (!in_array($line = fgets($connection), [false, "\r\n", "\n"], true)) {
        $header = explode(':', $line, 2);
        $headers[strtolower(trim($header[0]))] = trim(isset($header[1]) ? $header[1] : '');
    }
    $body = '';
    $length = isset($headers['content-length']) ? (int) $headers['content-length'] : 0;
    while (strlen($body) < $length && !feof($connection)) {
        $body .= fread($connection, $length - strlen($body));
    }
    $method = $requestLine[0];
    $target = isset($requestLine[1]) ? $requestLine[1] : '';

    $status = '200 OK';
    $responseHeaders = ['Content-Type: application/json'];
    $response = (string) json_encode(['method' => $method, 'target' => $target, 'headers' => $headers, 'body' => $body]);
    if (1 === preg_match('#^/status/(\d{3})$#', $target, $matches)) {
        $status = $matches[1].' Test Status';
        $responseHeaders = ['X-Test: first', 'x-test: second'];
        $response = '204' === $matches[1] ? '' : 'status '.$matches[1];
    } elseif ('/redirect' === $target) {
        $status = '302 Found';
        $responseHeaders = ['Location: /echo'];
        $response = 'redirect';
    } elseif ('/slow' === $target) {
        sleep(2);
    }
    if ('HEAD' === $method) {
        $response = '';
    }
    $responseHeaders[] = 'Content-Length: '.strlen($response);
    $responseHeaders[] = 'Connection: close';
    fwrite($connection, 'HTTP/1.1 '.$status."\r\n".implode("\r\n", $responseHeaders)."\r\n\r\n".$response);
    fclose($connection);
}
