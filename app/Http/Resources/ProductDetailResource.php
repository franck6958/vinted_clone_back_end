<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductDetailResource extends JsonResource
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
            
            // Relations complètes
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
                'parent' => $this->category->parent ? [
                    'id' => $this->category->parent->id,
                    'name' => $this->category->parent->name,
                ] : null,
            ],
            
            'brand' => $this->brand ? [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
                'slug' => $this->brand->slug,
                'logo_url' => $this->brand->logo_url,
            ] : null,
            
            'size' => $this->size ? [
                'id' => $this->size->id,
                'name' => $this->size->name,
                'type' => $this->size->type,
            ] : null,
            
            'color' => $this->color ? [
                'id' => $this->color->id,
                'name' => $this->color->name,
                'hex_code' => $this->color->hex_code,
            ] : null,
            
            'condition' => [
                'id' => $this->condition->id,
                'name' => $this->condition->name,
                'description' => $this->condition->description,
            ],
            
            'images' => $this->images->map(function ($image) {
                return [
                    'id' => $image->id,
                    'url' => $image->url,
                    'thumbnail_url' => $image->thumbnail_url,
                    'is_primary' => $image->is_primary,
                    'order' => $image->order,
                ];
            }),
            
            'seller' => [
                'id' => $this->user->id,
                'username' => $this->user->username,
                'full_name' => $this->user->profile->full_name ?? null,
                'avatar' => $this->user->profile->avatar_url ?? null,
                'bio' => $this->user->profile->bio ?? null,
                'rating' => (float) ($this->user->profile->rating ?? 0),
                'total_sales' => $this->user->profile->total_sales ?? 0,
                'city' => $this->user->profile->city ?? null,
                'country' => $this->user->profile->country ?? null,
                'member_since' => $this->user->created_at->format('Y-m-d'),
            ],
            
            // Métadonnées
            'is_favorited' => $this->when(auth('api')->check(), function () {
                return auth('api')->user()->hasFavorited($this->resource);
            }),
            
            'can_edit' => $this->when(auth('api')->check(), function () {
                return $this->isOwnedBy(auth('api')->user());
            }),
            
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}