<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ReviewController extends Controller
{
    /**
     * Créer un avis après une commande
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|exists:orders,id',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
            'type' => 'required|in:seller,buyer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $order = Order::with(['buyer', 'seller'])->find($request->order_id);
        $user = auth('api')->user();

        // Vérifier que la commande est complétée
        if ($order->status !== 'completed') {
            return response()->json([
                'success' => false,
                'message' => 'Order must be completed before reviewing'
            ], 400);
        }

        // Déterminer reviewer et reviewee
        if ($request->type === 'seller') {
            // L'acheteur note le vendeur
            if ($order->buyer_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }
            $reviewerId = $order->buyer_id;
            $revieweeId = $order->seller_id;
        } else {
            // Le vendeur note l'acheteur
            if ($order->seller_id !== $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized'
                ], 403);
            }
            $reviewerId = $order->seller_id;
            $revieweeId = $order->buyer_id;
        }

        // Vérifier si un avis existe déjà
        $existingReview = Review::where('order_id', $order->id)
            ->where('reviewer_id', $reviewerId)
            ->where('type', $request->type)
            ->first();

        if ($existingReview) {
            return response()->json([
                'success' => false,
                'message' => 'You have already reviewed this order'
            ], 400);
        }

        DB::beginTransaction();

        try {
            // Créer l'avis
            $review = Review::create([
                'order_id' => $order->id,
                'reviewer_id' => $reviewerId,
                'reviewee_id' => $revieweeId,
                'rating' => $request->rating,
                'comment' => $request->comment,
                'type' => $request->type,
            ]);

            // Mettre à jour la note moyenne du reviewee
            $this->updateUserRating($revieweeId);

            DB::commit();

            $review->load(['reviewer.profile', 'reviewee.profile', 'order']);

            return response()->json([
                'success' => true,
                'message' => 'Review submitted successfully',
                'data' => [
                    'id' => $review->id,
                    'order_number' => $review->order->order_number,
                    'reviewer' => [
                        'id' => $review->reviewer->id,
                        'username' => $review->reviewer->username,
                        'avatar' => $review->reviewer->profile->avatar_url ?? null,
                    ],
                    'reviewee' => [
                        'id' => $review->reviewee->id,
                        'username' => $review->reviewee->username,
                        'rating' => $review->reviewee->profile->rating ?? 0,
                    ],
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'type' => $review->type,
                    'created_at' => $review->created_at->toIso8601String(),
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit review',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir les avis d'un utilisateur
     */
    public function getUserReviews($userId)
    {
        $user = User::find($userId);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $reviews = Review::with(['reviewer.profile', 'order'])
            ->where('reviewee_id', $userId)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $stats = [
            'total_reviews' => Review::where('reviewee_id', $userId)->count(),
            'average_rating' => $user->profile->rating ?? 0,
            'rating_distribution' => [
                '5_stars' => Review::where('reviewee_id', $userId)->where('rating', 5)->count(),
                '4_stars' => Review::where('reviewee_id', $userId)->where('rating', 4)->count(),
                '3_stars' => Review::where('reviewee_id', $userId)->where('rating', 3)->count(),
                '2_stars' => Review::where('reviewee_id', $userId)->where('rating', 2)->count(),
                '1_star' => Review::where('reviewee_id', $userId)->where('rating', 1)->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $reviews->map(function ($review) {
                return [
                    'id' => $review->id,
                    'reviewer' => [
                        'id' => $review->reviewer->id,
                        'username' => $review->reviewer->username,
                        'avatar' => $review->reviewer->profile->avatar_url ?? null,
                    ],
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'type' => $review->type,
                    'created_at' => $review->created_at->diffForHumans(),
                ];
            }),
            'stats' => $stats,
            'meta' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
            ]
        ]);
    }

    /**
     * Obtenir mes avis donnés
     */
    public function myReviews()
    {
        $user = auth('api')->user();

        $reviews = Review::with(['reviewee.profile', 'order'])
            ->where('reviewer_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $reviews->map(function ($review) {
                return [
                    'id' => $review->id,
                    'order_number' => $review->order->order_number,
                    'reviewee' => [
                        'id' => $review->reviewee->id,
                        'username' => $review->reviewee->username,
                        'avatar' => $review->reviewee->profile->avatar_url ?? null,
                    ],
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'type' => $review->type,
                    'created_at' => $review->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'total' => $reviews->total(),
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
            ]
        ]);
    }

    /**
     * Vérifier si je peux noter cette commande
     */
    public function canReview($orderId)
    {
        $order = Order::find($orderId);

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found'
            ], 404);
        }

        $user = auth('api')->user();

        $canReviewSeller = false;
        $canReviewBuyer = false;

        if ($order->buyer_id === $user->id && $order->status === 'completed') {
            $canReviewSeller = !Review::where('order_id', $orderId)
                ->where('reviewer_id', $user->id)
                ->where('type', 'seller')
                ->exists();
        }

        if ($order->seller_id === $user->id && $order->status === 'completed') {
            $canReviewBuyer = !Review::where('order_id', $orderId)
                ->where('reviewer_id', $user->id)
                ->where('type', 'buyer')
                ->exists();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'can_review_seller' => $canReviewSeller,
                'can_review_buyer' => $canReviewBuyer,
            ]
        ]);
    }

    /**
     * Mettre à jour la note moyenne d'un utilisateur
     */
    private function updateUserRating($userId)
    {
        $averageRating = Review::where('reviewee_id', $userId)
            ->avg('rating');

        $user = User::find($userId);
        if ($user && $user->profile) {
            $user->profile->update([
                'rating' => round($averageRating, 2)
            ]);
        }
    }

    /**
     * Supprimer un avis (optionnel - seulement admin)
     */
    public function destroy($reviewId)
    {
        $review = Review::find($reviewId);

        if (!$review) {
            return response()->json([
                'success' => false,
                'message' => 'Review not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Seul le reviewer ou un admin peut supprimer
        if ($review->reviewer_id !== $user->id && $user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        try {
            $revieweeId = $review->reviewee_id;
            $review->delete();

            // Mettre à jour la note moyenne
            $this->updateUserRating($revieweeId);

            return response()->json([
                'success' => true,
                'message' => 'Review deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete review',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}