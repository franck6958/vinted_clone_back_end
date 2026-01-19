<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transformer la ressource en tableau.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->when($this->id === auth('api')->id(), $this->email),
            'role' => $this->role,
            'is_verified' => $this->is_verified,
            
            'profile' => [
                'first_name' => $this->profile->first_name ?? null,
                'last_name' => $this->profile->last_name ?? null,
                'full_name' => $this->profile->full_name ?? null,
                'avatar' => $this->profile->avatar_url ?? null,
                'bio' => $this->profile->bio ?? null,
                'city' => $this->profile->city ?? null,
                'country' => $this->profile->country ?? null,
                'rating' => (float) ($this->profile->rating ?? 0),
                'total_sales' => $this->profile->total_sales ?? 0,
            ],
            
            'stats' => [
                'products_count' => $this->products()->active()->count(),
                'followers_count' => $this->followers()->count(),
                'following_count' => $this->following()->count(),
            ],
            
            'is_following' => $this->when(auth('api')->check() && auth('api')->id() !== $this->id, function () {
                return auth('api')->user()->isFollowing($this->resource);
            }),
            
            'member_since' => $this->created_at->format('Y-m-d'),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}