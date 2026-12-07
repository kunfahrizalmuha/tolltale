<?php
// A stand-in for api.telegram.org that logs every call (method and payload) to calls.log.
$dir = __DIR__;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
if (!preg_match('#^/bot([^/]+)/(\w+)$#', $path, $m)) {
    http_response_code(404);
    echo json_encode(array('ok' => false, 'description' => 'Not Found'));
    return true;
}
$body = json_decode(file_get_contents('php://input'), true) ?: array();
file_put_contents($dir . '/calls.log', json_encode(array('m' => $m[2], 'b' => $body)) . "\n", FILE_APPEND);
switch ($m[2]) {
    case 'getMe':
        echo json_encode(array('ok' => true, 'result' => array('id' => 1, 'is_bot' => true, 'username' => 'tolltalebot')));
        break;
    case 'getUpdates':
        echo json_encode(array('ok' => true, 'result' => array()));
        break;
    case 'sendMessage':
        echo json_encode(array('ok' => true, 'result' => array('message_id' => rand(100, 99999), 'chat' => array('id' => $body['chat_id']))));
        break;
    default:
        echo json_encode(array('ok' => true, 'result' => true));
}
return true;
