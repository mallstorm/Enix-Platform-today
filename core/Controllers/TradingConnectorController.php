<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingServerConnectorService;

final class TradingConnectorController extends BaseController
{
    public function claimAction(): void
    {
        try {
            $result = (new TradingServerConnectorService($this->db, ROOT_DIR))->claimJob((string)file_get_contents('php://input'), $this->headers(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->json(['ok'=>true,'data'=>$result]);
        } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$e->getMessage()], 422); }
    }

    public function submitAction(): void
    {
        try {
            $result = (new TradingServerConnectorService($this->db, ROOT_DIR))->submitJobSnapshot((string)file_get_contents('php://input'), $this->headers(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->json(['ok'=>true,'data'=>$result]);
        } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$e->getMessage()], 422); }
    }

    public function failAction(): void
    {
        try {
            $result = (new TradingServerConnectorService($this->db, ROOT_DIR))->reportJobFailure((string)file_get_contents('php://input'), $this->headers(), (string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->json(['ok'=>true,'data'=>$result]);
        } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$e->getMessage()], 422); }
    }

    private function headers(): array
    {
        return [
            'token'=>(string)($_SERVER['HTTP_X_ENIX_CONNECTOR_TOKEN'] ?? ''),
            'timestamp'=>(string)($_SERVER['HTTP_X_ENIX_CONNECTOR_TIMESTAMP'] ?? ''),
            'nonce'=>(string)($_SERVER['HTTP_X_ENIX_CONNECTOR_NONCE'] ?? ''),
            'signature'=>(string)($_SERVER['HTTP_X_ENIX_CONNECTOR_SIGNATURE'] ?? ''),
        ];
    }
}
