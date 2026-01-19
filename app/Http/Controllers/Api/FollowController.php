<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Follow;
use App\Models\User;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    /**
     * Obtenir les abonnés d'un utilisateur
     */
    public function followers($userId)
    {
        $user = User::find($userId);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $followers = User::with('profile')
            ->whereHas('following', function ($query) use ($userId) {
                $query->where('following_id', $userId);
            })
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($followers),
            'meta' => [
                'total' => $followers->total(),
                'current_page' => $followers->currentPage(),
                'last_page' => $followers->lastPage(),
            ]
        ]);
    }

    /**
     * Obtenir les utilisateurs suivis
     */
    public function following($userId)
    {
        $user = User::find($userId);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $following = User::with('profile')
            ->whereHas('followers', function ($query) use ($userId) {
                $query->where('follower_id', $userId);
            })
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($following),
            'meta' => [
                'total' => $following->total(),
                'current_page' => $following->currentPage(),
                'last_page' => $following->lastPage(),
            ]
        ]);
    }

    /**
     * Suivre un utilisateur
     */
    public function store($userId)
    {
        $userToFollow = User::find($userId);

        if (!$userToFollow) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $currentUser = auth('api')->user();

        // Ne pas se suivre soi-même
        if ($currentUser->id === $userToFollow->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot follow yourself'
            ], 400);
        }

        // Vérifier si déjà suivi
        $exists = Follow::where('follower_id', $currentUser->id)
            ->where('following_id', $userId)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'You are already following this user'
            ], 400);
        }

        try {
            Follow::create([
                'follower_id' => $currentUser->id,
                'following_id' => $userId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User followed successfully',
                'data' => [
                    'followers_count' => $userToFollow->followers()->count(),
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to follow user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Ne plus suivre un utilisateur
     */
    public function destroy($userId)
    {
        $userToUnfollow = User::find($userId);

        if (!$userToUnfollow) {
            return response()->json([
                'success' => false,
                'message' => 'User not found'
            ], 404);
        }

        $currentUser = auth('api')->user();

        $follow = Follow::where('follower_id', $currentUser->id)
            ->where('following_id', $userId)
            ->first();

        if (!$follow) {
            return response()->json([
                'success' => false,
                'message' => 'You are not following this user'
            ], 404);
        }

        try {
            $follow->delete();

            return response()->json([
                'success' => true,
                'message' => 'User unfollowed successfully',
                'data' => [
                    'followers_count' => $userToUnfollow->followers()->count(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to unfollow user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Vérifier si on suit un utilisateur
     */
    public function check($userId)
    {
        $currentUser = auth('api')->user();

        $isFollowing = Follow::where('follower_id', $currentUser->id)
            ->where('following_id', $userId)
            ->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'is_following' => $isFollowing
            ]
        ]);
    }

    /**
     * Obtenir ma liste d'abonnés
     */
    public function myFollowing()
    {
        $currentUser = auth('api')->user();

        $following = User::with('profile')
            ->whereHas('followers', function ($query) use ($currentUser) {
                $query->where('follower_id', $currentUser->id);
            })
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($following),
            'meta' => [
                'total' => $following->total(),
                'current_page' => $following->currentPage(),
                'last_page' => $following->lastPage(),
            ]
        ]);
    }

    /**
     * Obtenir ma liste de suivis
     */
    public function myFollowers()
    {
        $currentUser = auth('api')->user();

        $followers = User::with('profile')
            ->whereHas('following', function ($query) use ($currentUser) {
                $query->where('following_id', $currentUser->id);
            })
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($followers),
            'meta' => [
                'total' => $followers->total(),
                'current_page' => $followers->currentPage(),
                'last_page' => $followers->lastPage(),
            ]
        ]);
    }
}