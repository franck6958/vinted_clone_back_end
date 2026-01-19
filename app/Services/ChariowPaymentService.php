<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

class ChariowPaymentService
{
    protected $client;
    protected $paymentUrl;
    protected $apiKey;
    protected $secretKey;
    protected $currency;

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 30,
            'verify' => true,
        ]);

        $this->paymentUrl = config('services.chariow.payment_url');
        $this->apiKey = config('services.chariow.api_key');
        $this->secretKey = config('services.chariow.secret_key');
        $this->currency = config('services.chariow.currency', 'XAF');
    }

    /**
     * Créer une session de paiement Chariow
     */
    public function createPaymentSession(array $data): array
    {
        try {
            $payload = [
                'amount' => $data['amount'],
                'currency' => $this->currency,
                'order_id' => $data['order_id'],
                'customer' => [
                    'name' => $data['customer_name'],
                    'email' => $data['customer_email'],
                    'phone' => $data['customer_phone'] ?? null,
                ],
                'metadata' => [
                    'order_number' => $data['order_number'],
                    'items' => $data['items'] ?? [],
                ],
                'success_url' => config('services.chariow.success_url') . '?order_id=' . $data['order_id'],
                'cancel_url' => config('services.chariow.cancel_url') . '?order_id=' . $data['order_id'],
            ];

            // Signature de la requête
            $signature = $this->generateSignature($payload);

            $response = $this->client->post($this->paymentUrl, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                    'X-Signature' => $signature,
                ],
                'json' => $payload,
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            return [
                'success' => true,
                'data' => $result,
            ];

        } catch (GuzzleException $e) {
            Log::error('Chariow Payment Error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Payment initialization failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Vérifier le statut d'un paiement
     */
    public function verifyPayment(string $transactionId): array
    {
        try {
            $response = $this->client->get($this->paymentUrl . '/verify/' . $transactionId, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            return [
                'success' => true,
                'data' => $result,
            ];

        } catch (GuzzleException $e) {
            Log::error('Chariow Verification Error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Payment verification failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Valider le webhook Chariow
     */
    public function validateWebhook(array $payload, string $signature): bool
    {
        $expectedSignature = $this->generateSignature($payload);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Générer une signature pour la sécurité
     */
    private function generateSignature(array $payload): string
    {
        $dataString = json_encode($payload);
        return hash_hmac('sha256', $dataString, $this->secretKey);
    }

    /**
     * Rembourser un paiement
     */
    public function refundPayment(string $transactionId, float $amount): array
    {
        try {
            $payload = [
                'transaction_id' => $transactionId,
                'amount' => $amount,
                'reason' => 'Customer request',
            ];

            $signature = $this->generateSignature($payload);

            $response = $this->client->post($this->paymentUrl . '/refund', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                    'X-Signature' => $signature,
                ],
                'json' => $payload,
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            return [
                'success' => true,
                'data' => $result,
            ];

        } catch (GuzzleException $e) {
            Log::error('Chariow Refund Error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Refund failed',
                'error' => $e->getMessage(),
            ];
        }
    }
}