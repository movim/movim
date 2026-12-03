<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Workers\Pusher\Pusher;
use Movim\Bootstrap;
use Psr\Http\Message\ServerRequestInterface;
use React\EventLoop\Loop;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

$bootstrap = new Bootstrap;
$bootstrap->boot(true);

$loop = Loop::get();
$pusher = new Pusher;

$handler = function (ServerRequestInterface $request) use ($pusher): Response {
    $data = json_decode((string) $request->getBody());

    try {
        $pusher->send(
            userId: $data->user_id,
            linkerPushEndpoints: (array) $data->linker_push_endpoints,
            title: $data->title,
            tag: $data->tag,
            body: $data->body,
            picture: $data->picture,
            actions: $data->actions,
            data: (array) $data->data,
        );
    } catch (\Throwable $error) {
        \logError($error);
        return new Response(Response::STATUS_INTERNAL_SERVER_ERROR);
    }

    return new Response(Response::STATUS_NO_CONTENT);
};

$server = new HttpServer($handler);
$server->on('error', function (Throwable $e) {
    \logError($e);
});

$path = 'unix://' . PUSHER_SOCKET;
$server->listen(new SocketServer($path));
