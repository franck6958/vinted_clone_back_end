<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\ProductDetailResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProductController extends Controller
{
    protected $imageService;

    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * Afficher une liste de produits
     */
    public function index(Request $request)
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
        ])
        ->active();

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

        // Recherche par titre/description
        if ($request->has('search')) {
            $query->whereRaw('MATCH(title, description) AGAINST(? IN BOOLEAN MODE)', [$request->search]);
        }

        // Tri
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        
        $allowedSorts = ['created_at', 'price', 'views_count', 'favorites_count'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Pagination
        $perPage = $request->get('per_page', 20);
        $products = $query->paginate($perPage);

        return new ProductCollection($products);
    }

    /**
     * Créer un nouveau produit
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'price' => 'required|numeric|min:0',
            'original_price' => 'nullable|numeric|min:0',
            'category_id' => 'required|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'size_id' => 'nullable|exists:sizes,id',
            'color_id' => 'nullable|exists:colors,id',
            'condition_id' => 'required|exists:conditions,id',
            'is_negotiable' => 'boolean',
            'is_exchangeable' => 'boolean',
            'images' => 'required|array|min:1|max:10',
            'images.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120', // 5MB max
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();

        try {
            // Créer le produit
            $product = Product::create([
                'user_id' => auth('api')->id(),
                'title' => $request->title,
                'description' => $request->description,
                'price' => $request->price,
                'original_price' => $request->original_price,
                'category_id' => $request->category_id,
                'brand_id' => $request->brand_id,
                'size_id' => $request->size_id,
                'color_id' => $request->color_id,
                'condition_id' => $request->condition_id,
                'is_negotiable' => $request->get('is_negotiable', true),
                'is_exchangeable' => $request->get('is_exchangeable', false),
                'status' => 'active',
            ]);

            // Upload des images
            foreach ($request->file('images') as $index => $imageFile) {
                if ($this->imageService->validateImage($imageFile)) {
                    $paths = $this->imageService->uploadProductImage($imageFile, $product->id);
                    
                    ProductImage::create([
                        'product_id' => $product->id,
                        'path' => $paths['path'],
                        'thumbnail_path' => $paths['thumbnail_path'],
                        'order' => $index,
                        'is_primary' => $index === 0, // Première image = primaire
                    ]);
                }
            }

            DB::commit();

            // Charger les relations
            $product->load([
                'category', 
                'brand', 
                'size', 
                'color', 
                'condition', 
                'images',
                'user.profile'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully',
                'data' => new ProductDetailResource($product)
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to create product',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Afficher le produit spécifié
     */
    public function show($id)
    {
        $product = Product::with([
            'category.parent',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'user.profile'
        ])->find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        // Incrémenter le compteur de vues
        $product->incrementViews();

        return response()->json([
            'success' => true,
            'data' => new ProductDetailResource($product)
        ]);
    }

    /**
     * Mettre à jour le produit spécifié
     */
    public function update(Request $request, $id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        // Vérifier la propriété
        if (!$product->isOwnedBy(auth('api')->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'price' => 'sometimes|required|numeric|min:0',
            'original_price' => 'nullable|numeric|min:0',
            'category_id' => 'sometimes|required|exists:categories,id',
            'brand_id' => 'nullable|exists:brands,id',
            'size_id' => 'nullable|exists:sizes,id',
            'color_id' => 'nullable|exists:colors,id',
            'condition_id' => 'sometimes|required|exists:conditions,id',
            'is_negotiable' => 'boolean',
            'is_exchangeable' => 'boolean',
            'status' => 'sometimes|in:draft,active,sold,reserved,archived',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $product->update($request->only([
                'title',
                'description',
                'price',
                'original_price',
                'category_id',
                'brand_id',
                'size_id',
                'color_id',
                'condition_id',
                'is_negotiable',
                'is_exchangeable',
                'status',
            ]));

            $product->load([
                'category',
                'brand',
                'size',
                'color',
                'condition',
                'images',
                'user.profile'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Product updated successfully',
                'data' => new ProductDetailResource($product)
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update product',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Supprimer le produit spécifié
     */
    public function destroy($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        // Vérifier la propriété
        if (!$product->isOwnedBy(auth('api')->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        try {
            // Supprimer les images du storage
            $this->imageService->deleteProductImages($product->id);

            // Soft delete du produit
            $product->delete();

            return response()->json([
                'success' => true,
                'message' => 'Product deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete product',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir les produits de l'utilisateur
     */
    public function myProducts(Request $request)
    {
        $query = Product::with([
            'category',
            'brand',
            'size',
            'color',
            'condition',
            'images',
            'primaryImage'
        ])
        ->where('user_id', auth('api')->id());

        // Filtre par statut
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $products = $query->orderBy('created_at', 'desc')->paginate(20);

        return new ProductCollection($products);
    }

    /**
     * Ajouter des images à un produit existant
     */
    public function addImages(Request $request, $id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        if (!$product->isOwnedBy(auth('api')->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'images' => 'required|array|min:1|max:10',
            'images.*' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $currentImagesCount = $product->images()->count();
            $maxOrder = $product->images()->max('order') ?? -1;

            foreach ($request->file('images') as $index => $imageFile) {
                if ($currentImagesCount + $index >= 10) {
                    break; // Max 10 images
                }

                if ($this->imageService->validateImage($imageFile)) {
                    $paths = $this->imageService->uploadProductImage($imageFile, $product->id);
                    
                    ProductImage::create([
                        'product_id' => $product->id,
                        'path' => $paths['path'],
                        'thumbnail_path' => $paths['thumbnail_path'],
                        'order' => $maxOrder + $index + 1,
                        'is_primary' => false,
                    ]);
                }
            }

            $product->load('images');

            return response()->json([
                'success' => true,
                'message' => 'Images added successfully',
                'data' => $product->images
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add images',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Supprimer une image de produit
     */
    public function deleteImage($productId, $imageId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        if (!$product->isOwnedBy(auth('api')->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $image = ProductImage::where('product_id', $productId)
            ->where('id', $imageId)
            ->first();

        if (!$image) {
            return response()->json([
                'success' => false,
                'message' => 'Image not found'
            ], 404);
        }

        // Empêcher la suppression si c'est la seule image
        if ($product->images()->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete the only image'
            ], 400);
        }

        try {
            $this->imageService->deleteProductImage($image->path, $image->thumbnail_path);
            $image->delete();

            return response()->json([
                'success' => true,
                'message' => 'Image deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete image',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Définir l'image principale
     */
    public function setPrimaryImage($productId, $imageId)
    {
        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found'
            ], 404);
        }

        if (!$product->isOwnedBy(auth('api')->user())) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $image = ProductImage::where('product_id', $productId)
            ->where('id', $imageId)
            ->first();

        if (!$image) {
            return response()->json([
                'success' => false,
                'message' => 'Image not found'
            ], 404);
        }

        try {
            // Retirer le statut primaire des autres images
            ProductImage::where('product_id', $productId)
                ->update(['is_primary' => false]);

            // Définir la nouvelle image primaire
            $image->update(['is_primary' => true]);

            return response()->json([
                'success' => true,
                'message' => 'Primary image updated successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update primary image',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}