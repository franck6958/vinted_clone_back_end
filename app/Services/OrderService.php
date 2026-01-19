<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    protected $chariowService;

    public function __construct(ChariowPaymentService $chariowService)
    {
        $this->chariowService = $chariowService;
    }

    /**
     * Créer une nouvelle commande
     */
    public function createOrder(array $data, $buyerId): array
    {
        DB::beginTransaction();

        try {
            // Récupérer le produit
            $product = Product::with('user')->find($data['product_id']);

            if (!$product) {
                throw new \Exception('Product not found');
            }

            if (!$product->isAvailable()) {
                throw new \Exception('Product is not available');
            }

            // Empêcher d'acheter son propre produit
            if ($product->user_id === $buyerId) {
                throw new \Exception('You cannot buy your own product');
            }

            // Calculer les montants
            $subtotal = $product->price * ($data['quantity'] ?? 1);
            $shippingCost = $data['shipping_cost'] ?? 0;
            $serviceFee = $this->calculateServiceFee($subtotal);
            $total = $subtotal + $shippingCost + $serviceFee;

            // Générer un numéro de commande unique
            $orderNumber = $this->generateOrderNumber();

            // Créer la commande
            $order = Order::create([
                'order_number' => $orderNumber,
                'buyer_id' => $buyerId,
                'seller_id' => $product->user_id,
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'service_fee' => $serviceFee,
                'total' => $total,
                'status' => 'pending',
            ]);

            // Créer l'item de commande
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'price' => $product->price,
                'quantity' => $data['quantity'] ?? 1,
            ]);

            // Réserver le produit
            $product->update(['status' => 'reserved']);

            DB::commit();

            return [
                'success' => true,
                'order' => $order->load(['items.product', 'buyer', 'seller']),
            ];

        } catch (\Exception $e) {
            DB::rollBack();

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Initier le paiement Chariow
     */
    public function initiatePayment(Order $order): array
    {
        $buyer = $order->buyer;
        $buyerProfile = $buyer->profile;

        $paymentData = [
            'amount' => $order->total,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'customer_name' => $buyerProfile->full_name ?? $buyer->username,
            'customer_email' => $buyer->email,
            'customer_phone' => $buyer->phone,
            'items' => $order->items->map(function ($item) {
                return [
                    'product_id' => $item->product_id,
                    'title' => $item->product->title,
                    'quantity' => $item->quantity,
                    'price' => $item->price,
                ];
            })->toArray(),
        ];

        $response = $this->chariowService->createPaymentSession($paymentData);

        if ($response['success']) {
            // Créer un enregistrement de paiement
            Payment::create([
                'order_id' => $order->id,
                'transaction_id' => $response['data']['transaction_id'] ?? Str::uuid(),
                'payment_method' => 'chariow',
                'amount' => $order->total,
                'status' => 'pending',
                'metadata' => json_encode($response['data']),
            ]);
        }

        return $response;
    }

    /**
     * Traiter le paiement réussi
     */
    public function handleSuccessfulPayment(Order $order, string $transactionId): bool
    {
        DB::beginTransaction();

        try {
            // Mettre à jour le paiement
            $payment = Payment::where('order_id', $order->id)
                ->where('transaction_id', $transactionId)
                ->first();

            if ($payment) {
                $payment->update(['status' => 'completed']);
            }

            // Mettre à jour la commande
            $order->update(['status' => 'paid']);

            // Marquer le produit comme vendu
            foreach ($order->items as $item) {
                $item->product->update(['status' => 'sold']);
            }

            // Créer une transaction pour le vendeur (escrow - fonds bloqués)
            Transaction::create([
                'user_id' => $order->seller_id,
                'order_id' => $order->id,
                'type' => 'credit',
                'amount' => $order->subtotal - $order->service_fee,
                'description' => 'Sale of product (pending delivery confirmation)',
                'balance_after' => 0, // Sera mis à jour après confirmation de livraison
            ]);

            DB::commit();

            // TODO: Envoyer les notifications
            // - Email au vendeur
            // - Email à l'acheteur
            // - Notification push

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Payment processing error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Annuler une commande
     */
    public function cancelOrder(Order $order, string $reason): bool
    {
        DB::beginTransaction();

        try {
            // Libérer le produit
            foreach ($order->items as $item) {
                if ($item->product->status === 'reserved') {
                    $item->product->update(['status' => 'active']);
                }
            }

            // Mettre à jour la commande
            $order->update([
                'status' => 'cancelled',
            ]);

            // Si le paiement a été effectué, initier un remboursement
            $payment = $order->payment;
            if ($payment && $payment->status === 'completed') {
                $refundResult = $this->chariowService->refundPayment(
                    $payment->transaction_id,
                    $payment->amount
                );

                if ($refundResult['success']) {
                    $payment->update(['status' => 'refunded']);
                    $order->update(['status' => 'refunded']);
                }
            }

            DB::commit();

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Order cancellation error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Calculer les frais de service (par exemple 10%)
     */
    private function calculateServiceFee(float $subtotal): float
    {
        $feePercentage = config('app.service_fee_percentage', 10);
        return round($subtotal * ($feePercentage / 100), 2);
    }

    /**
     * Générer un numéro de commande unique
     */
    private function generateOrderNumber(): string
    {
        do {
            $orderNumber = 'ORD-' . strtoupper(Str::random(8));
        } while (Order::where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }

    /**
     * Confirmer la livraison
     */
    public function confirmDelivery(Order $order): bool
    {
        DB::beginTransaction();

        try {
            $order->update(['status' => 'completed']);

            // Libérer les fonds au vendeur
            $sellerAmount = $order->subtotal - $order->service_fee;

            Transaction::create([
                'user_id' => $order->seller_id,
                'order_id' => $order->id,
                'type' => 'credit',
                'amount' => $sellerAmount,
                'description' => 'Payment received for order ' . $order->order_number,
                'balance_after' => $sellerAmount, // Calculer le vrai solde
            ]);

            // Mettre à jour les statistiques du vendeur
            $sellerProfile = $order->seller->profile;
            if ($sellerProfile) {
                $sellerProfile->increment('total_sales');
            }

            DB::commit();

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Delivery confirmation error: ' . $e->getMessage());
            return false;
        }
    }
}