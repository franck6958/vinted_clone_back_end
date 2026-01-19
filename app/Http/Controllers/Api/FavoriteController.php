<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\ProductResource;
use App\Models\Favorite;
use App\Models\Product;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /**
     * Obtenir les produits favoris de l'utilisateur
     */
    public function index(Request $request)
    {
        $user = auth('api')->user();

        $favorites = Product::with([
            'category',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'primaryImage',
            'user.profile'
        ])
        ->whereHas('favorites', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
        ->active()
        ->orderBy('favorites.created_at', 'desc')
        ->paginate(20);

        return new ProductCollection($favorites);
    }

    /**
     * Ajouter un produit aux favoris
     */
    public function store(Request $request, $productId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier si déjà en favoris
        $exists = Favorite::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Product already in favorites'
            ], 400);
        }

        try {
            // Ajouter aux favoris
            Favorite::create([
                'user_id' => $user->id,
                'product_id' => $productId,
            ]);

            // Incrémenter le compteur
            $product->increment('favorites_count');

            return response()->json([
                'success' => true,
                'message' => 'Product added to favorites',
                'data' => [
                    'favorites_count' => $product->fresh()->favorites_count
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add to favorites',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Retirer un produit des favoris
     */
    public function destroy($productId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        $user = auth('api')->user();

        $favorite = Favorite::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->first();

        if (!$favorite) {
            return response()->json([
                'success' => false,
                'message' => 'Product not in favorites'
            ], 404);
        }

        try {
            $favorite->delete();

            // Décrémenter le compteur
            if ($product->favorites_count > 0) {
                $product->decrement('favorites_count');
            }

            return response()->json([
                'success' => true,
                'message' => 'Product removed from favorites',
                'data' => [
                    'favorites_count' => $product->fresh()->favorites_count
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to remove from favorites',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Vérifier si le produit est en favoris
     */
    public function check($productId)
    {
        $user = auth('api')->user();

        $isFavorited = Favorite::where('user_id', $user->id)
            ->where('product_id', $productId)
            ->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'is_favorited' => $isFavorited
            ]
        ]);
    }

    /**
     * Obtenir le nombre de favoris
     */
    public function count()
    {
        $user = auth('api')->user();

        $count = Favorite::where('user_id', $user->id)->count();

        return response()->json([
            'success' => true,
            'data' => [
                'count' => $count
            ]
        ]);
    }
}