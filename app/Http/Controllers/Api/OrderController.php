<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    protected $orderService;

    public function __construct(OrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * Créer une nouvelle commande
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
            'quantity' => 'nullable|integer|min:1',
            'shipping_cost' => 'nullable|numeric|min:0',
            'shipping_address_id' => 'required|exists:user_addresses,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $result = $this->orderService->createOrder(
            $request->all(),
            auth('api')->id()
        );

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message']
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order created successfully',
            'data' => $result['order']
        ], 201);
    }

    /**
     * Initier le paiement
     */
    public function initiatePayment($orderId)
    {
        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        // Vérifier que c'est bien l'acheteur
        if ($order->buyer_id !== auth('api')->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        if ($order->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Order cannot be paid'
            ], 400);
        }

        $result = $this->orderService->initiatePayment($order);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message']
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Payment initiated successfully',
            'data' => [
                'payment_url' => $result['data']['payment_url'] ?? null,
                'transaction_id' => $result['data']['transaction_id'] ?? null,
            ]
        ]);
    }

    /**
     * Mes commandes (acheteur)
     */
    public function myOrders(Request $request)
    {
        $query = Order::with([
            'items.product.images',
            'seller.profile',
            'payment',
            'shipment'
        ])
        ->where('buyer_id', auth('api')->id());

        // Filtre par statut
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $orders
        ]);
    }

    /**
     * Mes ventes (vendeur)
     */
    public function mySales(Request $request)
    {
        $query = Order::with([
            'items.product.images',
            'buyer.profile',
            'payment',
            'shipment'
        ])
        ->where('seller_id', auth('api')->id());

        // Filtre par statut
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $orders = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $orders
        ]);
    }

    /**
     * Détails d'une commande
     */
    public function show($orderId)
    {
        $order = Order::with([
            'items.product.images',
            'buyer.profile',
            'seller.profile',
            'payment',
            'shipment.shippingMethod'
        ])->find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur a accès à cette commande
        if ($order->buyer_id !== $user->id && $order->seller_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $order
        ]);
    }

    /**
     * Annuler une commande
     */
    public function cancel(Request $request, $orderId)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier les permissions
        if ($order->buyer_id !== $user->id && $order->seller_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        if (!$order->canBeCancelled()) {
            return response()->json([
                'success' => false,
                'message' => 'Order cannot be cancelled'
            ], 400);
        }

        $result = $this->orderService->cancelOrder($order, $request->reason);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel order'
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Order cancelled successfully'
        ]);
    }

    /**
     * Confirmer la réception (acheteur)
     */
    public function confirmDelivery($orderId)
    {
        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        // Vérifier que c'est l'acheteur
        if ($order->buyer_id !== auth('api')->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        if ($order->status !== 'delivered') {
            return response()->json([
                'success' => false,
                'message' => 'Order has not been delivered yet'
            ], 400);
        }

        $result = $this->orderService->confirmDelivery($order);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to confirm delivery'
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Delivery confirmed successfully'
        ]);
    }

    /**
     * Statistiques de ventes
     */
    public function salesStats()
    {
        $user = auth('api')->user();

        $stats = [
            'total_sales' => Order::where('seller_id', $user->id)
                ->where('status', 'completed')
                ->count(),
            
            'total_revenue' => Order::where('seller_id', $user->id)
                ->where('status', 'completed')
                ->sum('subtotal'),
            
            'pending_orders' => Order::where('seller_id', $user->id)
                ->whereIn('status', ['pending', 'paid'])
                ->count(),
            
            'completed_this_month' => Order::where('seller_id', $user->id)
                ->where('status', 'completed')
                ->whereMonth('created_at', now()->month)
                ->count(),
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }
}