<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\UserResource;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SearchController extends Controller
{
    /**
     * Recherche globale (produits + utilisateurs)
     */
    public function global(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
            'type' => 'nullable|in:products,users,all',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $query = $request->input('query');
        $type = $request->input('type', 'all');

        $results = [];

        // Recherche de produits
        if ($type === 'products' || $type === 'all') {
            $products = Product::with([
                'category',
                'brand',
                'size',
                'color',
                'condition',
                'images',
                'primaryImage',
                'user.profile'
            ])
            ->active()
            ->where(function ($q) use ($query) {
                $q->where('title', 'LIKE', "%{$query}%")
                  ->orWhere('description', 'LIKE', "%{$query}%")
                  ->orWhereHas('brand', function ($q) use ($query) {
                      $q->where('name', 'LIKE', "%{$query}%");
                  })
                  ->orWhereHas('category', function ($q) use ($query) {
                      $q->where('name', 'LIKE', "%{$query}%");
                  });
            })
            ->limit(20)
            ->get();

            $results['products'] = [
                'count' => $products->count(),
                'data' => $products->map(fn($product) => new \App\Http\Resources\ProductResource($product))
            ];
        }

        // Recherche d'utilisateurs
        if ($type === 'users' || $type === 'all') {
            $users = User::with('profile')
                ->where('is_active', true)
                ->where(function ($q) use ($query) {
                    $q->where('username', 'LIKE', "%{$query}%")
                      ->orWhereHas('profile', function ($q) use ($query) {
                          $q->where('first_name', 'LIKE', "%{$query}%")
                            ->orWhere('last_name', 'LIKE', "%{$query}%");
                      });
                })
                ->limit(20)
                ->get();

            $results['users'] = [
                'count' => $users->count(),
                'data' => UserResource::collection($users)
            ];
        }

        return response()->json([
            'success' => true,
            'query' => $query,
            'results' => $results
        ]);
    }

    /**
     * Recherche de produits avec filtres avancés
     */
    public function products(Request $request)
    {
        $query = Product::with([
            'category',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'primaryImage',
            'user.profile'
        ])->active();

        // Recherche par texte
        if ($request->has('q') && $request->q) {
            $searchTerm = $request->q;
            $query->where(function ($q) use ($searchTerm) {
                $q->where('title', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('description', 'LIKE', "%{$searchTerm}%");
            });
        }

        // Filtres
        if ($request->has('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->has('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->has('size_id')) {
            $query->where('size_id', $request->size_id);
        }

        if ($request->has('color_id')) {
            $query->where('color_id', $request->color_id);
        }

        if ($request->has('condition_id')) {
            $query->where('condition_id', $request->condition_id);
        }

        // Filtre de prix
        if ($request->has('min_price')) {
            $query->where('price', '>=', $request->min_price);
        }

        if ($request->has('max_price')) {
            $query->where('price', '<=', $request->max_price);
        }

        // Filtre par ville/pays
        if ($request->has('city')) {
            $query->whereHas('user.profile', function ($q) use ($request) {
                $q->where('city', 'LIKE', "%{$request->city}%");
            });
        }

        if ($request->has('country')) {
            $query->whereHas('user.profile', function ($q) use ($request) {
                $q->where('country', $request->country);
            });
        }

        // Filtre par vendeur
        if ($request->has('seller_id')) {
            $query->where('user_id', $request->seller_id);
        }

        // Options booléennes
        if ($request->has('is_negotiable')) {
            $query->where('is_negotiable', $request->boolean('is_negotiable'));
        }

        if ($request->has('is_exchangeable')) {
            $query->where('is_exchangeable', $request->boolean('is_exchangeable'));
        }

        // Tri
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $allowedSorts = ['created_at', 'price', 'views_count', 'favorites_count', 'title'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Pagination
        $perPage = min($request->get('per_page', 20), 50); // Max 50
        $products = $query->paginate($perPage);

        return new ProductCollection($products);
    }

    /**
     * Suggestions de recherche (autocomplete)
     */
    public function suggestions(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $query = $request->input('query');

        // Suggestions de titres de produits
        $productTitles = Product::active()
            ->where('title', 'LIKE', "%{$query}%")
            ->distinct()
            ->limit(5)
            ->pluck('title');

        // Suggestions de marques
        $brands = \App\Models\Brand::where('name', 'LIKE', "%{$query}%")
            ->where('is_active', true)
            ->limit(5)
            ->get(['id', 'name', 'slug']);

        // Suggestions de catégories
        $categories = \App\Models\Category::where('name', 'LIKE', "%{$query}%")
            ->where('is_active', true)
            ->limit(5)
            ->get(['id', 'name', 'slug']);

        return response()->json([
            'success' => true,
            'suggestions' => [
                'products' => $productTitles,
                'brands' => $brands,
                'categories' => $categories,
            ]
        ]);
    }

    /**
     * Produits similaires (recommandations)
     */
    public function similar($productId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        // Trouver des produits similaires basés sur catégorie, marque, prix
        $similarProducts = Product::with([
            'category',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'primaryImage',
            'user.profile'
        ])
        ->active()
        ->where('id', '!=', $productId)
        ->where(function ($query) use ($product) {
            $query->where('category_id', $product->category_id)
                  ->orWhere('brand_id', $product->brand_id)
                  ->orWhereBetween('price', [
                      $product->price * 0.7,
                      $product->price * 1.3
                  ]);
        })
        ->limit(12)
        ->get();

        return response()->json([
            'success' => true,
            'data' => \App\Http\Resources\ProductResource::collection($similarProducts)
        ]);
    }

    /**
     * Produits populaires
     */
    public function popular(Request $request)
    {
        $timeframe = $request->get('timeframe', 'week'); // day, week, month

        $query = Product::with([
            'category',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'primaryImage',
            'user.profile'
        ])->active();

        // Filtrer par période
        switch ($timeframe) {
            case 'day':
                $query->where('created_at', '>=', now()->subDay());
                break;
            case 'week':
                $query->where('created_at', '>=', now()->subWeek());
                break;
            case 'month':
                $query->where('created_at', '>=', now()->subMonth());
                break;
        }

        // Trier par popularité (vues + favoris)
        $products = $query->orderByRaw('(views_count + favorites_count * 2) DESC')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => \App\Http\Resources\ProductResource::collection($products)
        ]);
    }
}