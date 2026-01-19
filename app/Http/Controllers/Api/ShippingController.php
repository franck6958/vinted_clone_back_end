<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShippingMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ShippingController extends Controller
{
    /**
     * Obtenir toutes les méthodes d'expédition disponibles
     */
    public function getMethods()
    {
        $methods = ShippingMethod::where('is_active', true)
            ->orderBy('base_price')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $methods->map(function ($method) {
                return [
                    'id' => $method->id,
                    'name' => $method->name,
                    'carrier' => $method->carrier,
                    'base_price' => (float) $method->base_price,
                    'estimated_days' => $method->estimated_days,
                ];
            })
        ]);
    }

    /**
     * Créer une expédition pour une commande (vendeur)
     */
    public function createShipment(Request $request, $orderId)
    {
        $validator = Validator::make($request->all(), [
            'shipping_method_id' => 'required|exists:shipping_methods,id',
            'tracking_number' => 'nullable|string|max:100',
            'carrier' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $order = Order::with(['buyer', 'seller'])->find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Seul le vendeur peut créer l'expédition
        if ($order->seller_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        // Vérifier que la commande est payée
        if ($order->status !== 'paid') {
            return response()->json([
                'success' => false,
                'message' => 'Order must be paid before shipping'
            ], 400);
        }

        // Vérifier qu'il n'y a pas déjà une expédition
        if ($order->shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment already exists for this order'
            ], 400);
        }

        DB::beginTransaction();

        try {
            // Créer l'expédition
            $shipment = Shipment::create([
                'order_id' => $order->id,
                'shipping_method_id' => $request->shipping_method_id,
                'tracking_number' => $request->tracking_number,
                'carrier' => $request->carrier,
                'status' => 'pending',
            ]);

            // Mettre à jour le statut de la commande
            $order->update(['status' => 'processing']);

            DB::commit();

            // TODO: Envoyer notification à l'acheteur

            $shipment->load('shippingMethod');

            return response()->json([
                'success' => true,
                'message' => 'Shipment created successfully',
                'data' => [
                    'id' => $shipment->id,
                    'order_id' => $shipment->order_id,
                    'shipping_method' => [
                        'name' => $shipment->shippingMethod->name,
                        'carrier' => $shipment->shippingMethod->carrier,
                    ],
                    'tracking_number' => $shipment->tracking_number,
                    'carrier' => $shipment->carrier,
                    'status' => $shipment->status,
                    'created_at' => $shipment->created_at->toIso8601String(),
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to create shipment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mettre à jour le statut d'expédition
     */
    public function updateShipmentStatus(Request $request, $shipmentId)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,in_transit,delivered,failed',
            'tracking_number' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $shipment = Shipment::with('order')->find($shipmentId);

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Shipment not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Seul le vendeur peut mettre à jour
        if ($shipment->order->seller_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        DB::beginTransaction();

        try {
            $updateData = ['status' => $request->status];

            // Si le statut passe à "in_transit", enregistrer la date d'expédition
            if ($request->status === 'in_transit' && !$shipment->shipped_at) {
                $updateData['shipped_at'] = now();
                $shipment->order->update(['status' => 'shipped']);
            }

            // Si le statut passe à "delivered", enregistrer la date de livraison
            if ($request->status === 'delivered' && !$shipment->delivered_at) {
                $updateData['delivered_at'] = now();
                $shipment->order->update(['status' => 'delivered']);
            }

            if ($request->has('tracking_number')) {
                $updateData['tracking_number'] = $request->tracking_number;
            }

            $shipment->update($updateData);

            DB::commit();

            // TODO: Envoyer notification à l'acheteur

            return response()->json([
                'success' => true,
                'message' => 'Shipment status updated successfully',
                'data' => [
                    'id' => $shipment->id,
                    'status' => $shipment->status,
                    'tracking_number' => $shipment->tracking_number,
                    'shipped_at' => $shipment->shipped_at?->toIso8601String(),
                    'delivered_at' => $shipment->delivered_at?->toIso8601String(),
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to update shipment status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir les détails d'une expédition
     */
    public function getShipmentDetails($orderId)
    {
        $order = Order::with(['shipment.shippingMethod'])->find($orderId);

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

        if (!$order->shipment) {
            return response()->json([
                'success' => false,
                'message' => 'No shipment found for this order'
            ], 404);
        }

        $shipment = $order->shipment;

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $shipment->id,
                'order_id' => $shipment->order_id,
                'shipping_method' => [
                    'name' => $shipment->shippingMethod->name,
                    'carrier' => $shipment->shippingMethod->carrier,
                    'estimated_days' => $shipment->shippingMethod->estimated_days,
                ],
                'tracking_number' => $shipment->tracking_number,
                'carrier' => $shipment->carrier,
                'status' => $shipment->status,
                'shipped_at' => $shipment->shipped_at?->toIso8601String(),
                'delivered_at' => $shipment->delivered_at?->toIso8601String(),
                'created_at' => $shipment->created_at->toIso8601String(),
            ]
        ]);
    }

    /**
     * Tracker l'expédition (simulation - intégration réelle avec API transporteur)
     */
    public function trackShipment($trackingNumber)
    {
        $shipment = Shipment::where('tracking_number', $trackingNumber)->first();

        if (!$shipment) {
            return response()->json([
                'success' => false,
                'message' => 'Tracking number not found'
            ], 404);
        }

        // TODO: Intégrer avec l'API du transporteur (DHL, FedEx, etc.)
        // Pour l'instant, on retourne les informations de notre base de données

        $timeline = [
            [
                'status' => 'Order placed',
                'date' => $shipment->created_at->toIso8601String(),
                'location' => 'Origin',
            ],
        ];

        if ($shipment->shipped_at) {
            $timeline[] = [
                'status' => 'Shipped',
                'date' => $shipment->shipped_at->toIso8601String(),
                'location' => 'In transit',
            ];
        }

        if ($shipment->delivered_at) {
            $timeline[] = [
                'status' => 'Delivered',
                'date' => $shipment->delivered_at->toIso8601String(),
                'location' => 'Destination',
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'tracking_number' => $shipment->tracking_number,
                'carrier' => $shipment->carrier,
                'current_status' => $shipment->status,
                'estimated_delivery' => $shipment->created_at
                    ->addDays($shipment->shippingMethod->estimated_days)
                    ->toIso8601String(),
                'timeline' => $timeline,
            ]
        ]);
    }
}