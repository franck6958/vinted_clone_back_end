<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Illuminate\Support\Str;

class ImageService
{
    /**
     * Upload et redimensionner une image de produit
     */
    public function uploadProductImage(UploadedFile $file, int $productId): array
    {
        // Générer un nom unique
        $filename = time() . '_' . Str::random(10) . '.' . $file->getClientOriginalExtension();
        
        // Chemins
        $originalPath = "products/{$productId}/{$filename}";
        $thumbnailPath = "products/{$productId}/thumbnails/thumb_{$filename}";

        // Créer les images redimensionnées
        $originalImage = Image::make($file);
        $thumbnailImage = Image::make($file);

        // Image originale (max 1200x1200, qualité optimisée)
        $originalImage->resize(1200, 1200, function ($constraint) {
            $constraint->aspectRatio();
            $constraint->upsize();
        });

        // Thumbnail (300x300)
        $thumbnailImage->fit(300, 300);

        // Sauvegarder les images
        Storage::disk('public')->put($originalPath, (string) $originalImage->encode('jpg', 85));
        Storage::disk('public')->put($thumbnailPath, (string) $thumbnailImage->encode('jpg', 80));

        return [
            'path' => $originalPath,
            'thumbnail_path' => $thumbnailPath,
        ];
    }

    /**
     * Supprimer une image de produit
     */
    public function deleteProductImage(string $path, ?string $thumbnailPath = null): bool
    {
        $deleted = Storage::disk('public')->delete($path);
        
        if ($thumbnailPath) {
            Storage::disk('public')->delete($thumbnailPath);
        }

        return $deleted;
    }

    /**
     * Supprimer toutes les images d'un produit
     */
    public function deleteProductImages(int $productId): bool
    {
        return Storage::disk('public')->deleteDirectory("products/{$productId}");
    }

    /**
     * Obtenir l'URL complète d'une image
     */
    public function getImageUrl(string $path): string
    {
        return Storage::disk('public')->url($path);
    }

    /**
     * Valider le type d'image
     */
    public function validateImage(UploadedFile $file): bool
    {
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
        $maxSize = 5 * 1024; // 5MB en KB

        return in_array($file->getMimeType(), $allowedMimeTypes) 
               && $file->getSize() / 1024 <= $maxSize;
    }
}