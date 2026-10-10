<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingPublisherService;

final class TradingPublisherController extends BaseController
{
    public function snapshotAction(): void
    {
        try {
            $raw = (string)file_get_contents('php://input');
            $headers = [
                'token'=>(string)($_SERVER['HTTP_X_ENIX_PUBLISHER_TOKEN']??''),
                'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_PUBLISHER_TIMESTAMP']??''),
                'nonce'=>(string)($_SERVER['HTTP_X_ENIX_PUBLISHER_NONCE']??''),
                'signature'=>(string)($_SERVER['HTTP_X_ENIX_PUBLISHER_SIGNATURE']??''),
            ];
            $ip=(string)($_SERVER['REMOTE_ADDR']??'');
            $result=(new TradingPublisherService($this->db, ROOT_DIR))->acceptSnapshot($raw,$headers,$ip);
            $this->json(['ok'=>true,'data'=>$result]);
        } catch (\Throwable $e) {
            $this->json(['ok'=>false,'error'=>$e->getMessage()],422);
        }
    }
}
