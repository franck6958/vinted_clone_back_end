<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transformer la ressource en tableau.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'price' => (float) $this->price,
            'original_price' => $this->original_price ? (float) $this->original_price : null,
            'discount_percentage' => $this->discount_percentage,
            'status' => $this->status,
            'is_negotiable' => $this->is_negotiable,
            'is_exchangeable' => $this->is_exchangeable,
            'is_featured' => $this->is_featured,
            'views_count' => $this->views_count,
            'favorites_count' => $this->favorites_count,
            
            // Relations
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ],
            
            'brand' => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
            ] : null,
            
            'size' => $this->size ? [
                'id' => $this->size->id,
                'name' => $this->size->name,
            ] : null,
            
            'color' => $this->color ? [
                'id' => $this->color->id,
                'name' => $this->color->name,
                'hex_code' => $this->color->hex_code,
            ] : null,
            
            'condition' => [
                'id' => $this->condition->id,
                'name' => $this->condition->name,
            ],
            
            'images' => $this->images->map(function ($image) {
                return [
                    'id' => $image->id,
                    'url' => $image->url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'is_primary' => $image->is_primary,
                ];
            }),
            
            'primary_image' => $this->primaryImage ? [
                'url' => $this->primaryImage->url,
                'thumbnail_url' => $this->primaryImage->thumbnail_url,
            ] : null,
            
            'seller' => [
                'id' => $this->user->id,
                'username' => $this->user->username,
                'avatar' => $this->user->profile->avatar_url ?? null,
                'rating' => $this->user->profile->rating ?? 0,
                'total_sales' => $this->user->profile->total_sales ?? 0,
            ],
            
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}