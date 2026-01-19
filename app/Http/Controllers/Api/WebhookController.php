<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\ChariowPaymentService;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    protected $chariowService;
    protected $orderService;

    public function __construct(
        ChariowPaymentService $chariowService,
        OrderService $orderService
    ) {
        $this->chariowService = $chariowService;
        $this->orderService = $orderService;
    }

    /**
     * Gérer les webhooks Chariow
     */
    public function handleChariowWebhook(Request $request)
    {
        // Récupérer la signature
        $signature = $request->header('X-Signature');
        $payload = $request->all();

        // Valider la signature
        if (!$this->chariowService->validateWebhook($payload, $signature)) {
            Log::warning('Invalid Chariow webhook signature');
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        // Traiter l'événement
        $eventType = $payload['event'] ?? null;

        switch ($eventType) {
            case 'payment.success':
                $this->handlePaymentSuccess($payload);
                break;

            case 'payment.failed':
                $this->handlePaymentFailed($payload);
                break;

            case 'refund.completed':
                $this->handleRefundCompleted($payload);
                break;

            default:
                Log::info('Unknown Chariow webhook event: ' . $eventType);
        }

        return response()->json(['status' => 'success'], 200);
    }

    /**
     * Traiter un paiement réussi
     */
    private function handlePaymentSuccess(array $payload)
    {
        $orderId = $payload['data']['order_id'] ?? null;
        $transactionId = $payload['data']['transaction_id'] ?? null;

        if (!$orderId || !$transactionId) {
            Log::error('Missing order_id or transaction_id in webhook');
            return;
        }

        $order = Order::find($orderId);

        if (!$order) {
            Log::error('Order not found: ' . $orderId);
            return;
        }

        $this->orderService->handleSuccessfulPayment($order, $transactionId);

        Log::info('Payment successful for order: ' . $order->order_number);
    }

    /**
     * Traiter un paiement échoué
     */
    private function handlePaymentFailed(array $payload)
    {
        $orderId = $payload['data']['order_id'] ?? null;

        if (!$orderId) {
            Log::error('Missing order_id in webhook');
            return;
        }

        $order = Order::find($orderId);

        if (!$order) {
            Log::error('Order not found: ' . $orderId);
            return;
        }

        $order->update(['status' => 'cancelled']);
        
        // Libérer le produit
        foreach ($order->items as $item) {
            $item->product->update(['status' => 'active']);
        }

        Log::info('Payment failed for order: ' . $order->order_number);
    }

    /**
     * Traiter un remboursement complété
     */
    private function handleRefundCompleted(array $payload)
    {
        $orderId = $payload['data']['order_id'] ?? null;

        if (!$orderId) {
            Log::error('Missing order_id in webhook');
            return;
        }

        $order = Order::find($orderId);

        if (!$order) {
            Log::error('Order not found: ' . $orderId);
            return;
        }

        $order->update(['status' => 'refunded']);
        
        if ($order->payment) {
            $order->payment->update(['status' => 'refunded']);
        }

        Log::info('Refund completed for order: ' . $order->order_number);
    }
}