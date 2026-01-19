<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Events\UserTyping;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MessageController extends Controller
{
    /**
     * Obtenir toutes les conversations de l'utilisateur
     */
    public function conversations(Request $request)
    {
        $user = auth('api')->user();

        $conversations = Conversation::with([
            'user1.profile',
            'user2.profile',
            'product.primaryImage',
            'messages' => function ($query) {
                $query->latest()->limit(1);
            }
        ])
        ->where(function ($query) use ($user) {
            $query->where('user1_id', $user->id)
                  ->orWhere('user2_id', $user->id);
        })
        ->orderBy('last_message_at', 'desc')
        ->paginate(20);

        $data = $conversations->map(function ($conversation) use ($user) {
            $otherUser = $conversation->user1_id === $user->id 
                ? $conversation->user2 
                : $conversation->user1;

            $lastMessage = $conversation->messages->first();
            
            $unreadCount = Message::where('conversation_id', $conversation->id)
                ->where('sender_id', '!=', $user->id)
                ->where('is_read', false)
                ->count();

            return [
                'id' => $conversation->id,
                'product' => $conversation->product ? [
                    'id' => $conversation->product->id,
                    'title' => $conversation->product->title,
                    'price' => $conversation->product->price,
                    'image' => $conversation->product->primaryImage->thumbnail_url ?? null,
                    'status' => $conversation->product->status,
                ] : null,
                'other_user' => [
                    'id' => $otherUser->id,
                    'username' => $otherUser->username,
                    'avatar' => $otherUser->profile->avatar_url ?? null,
                ],
                'last_message' => $lastMessage ? [
                    'content' => $lastMessage->content,
                    'type' => $lastMessage->type,
                    'sender_id' => $lastMessage->sender_id,
                    'is_read' => $lastMessage->is_read,
                    'created_at' => $lastMessage->created_at->toIso8601String(),
                ] : null,
                'unread_count' => $unreadCount,
                'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                'created_at' => $conversation->created_at->toIso8601String(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'total' => $conversations->total(),
                'current_page' => $conversations->currentPage(),
                'last_page' => $conversations->lastPage(),
            ]
        ]);
    }

    /**
     * Créer ou obtenir une conversation
     */
    public function createOrGetConversation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'product_id' => 'nullable|exists:products,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $currentUser = auth('api')->user();
        $otherUserId = $request->user_id;

        // Ne pas créer de conversation avec soi-même
        if ($currentUser->id === $otherUserId) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot create conversation with yourself'
            ], 400);
        }

        // Vérifier si la conversation existe déjà
        $conversation = Conversation::where('product_id', $request->product_id)
            ->where(function ($query) use ($currentUser, $otherUserId) {
                $query->where(function ($q) use ($currentUser, $otherUserId) {
                    $q->where('user1_id', $currentUser->id)
                      ->where('user2_id', $otherUserId);
                })->orWhere(function ($q) use ($currentUser, $otherUserId) {
                    $q->where('user1_id', $otherUserId)
                      ->where('user2_id', $currentUser->id);
                });
            })
            ->first();

        // Si la conversation n'existe pas, la créer
        if (!$conversation) {
            $conversation = Conversation::create([
                'user1_id' => $currentUser->id,
                'user2_id' => $otherUserId,
                'product_id' => $request->product_id,
            ]);
        }

        $conversation->load(['user1.profile', 'user2.profile', 'product.primaryImage']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $conversation->id,
                'product' => $conversation->product ? [
                    'id' => $conversation->product->id,
                    'title' => $conversation->product->title,
                    'price' => $conversation->product->price,
                    'image' => $conversation->product->primaryImage->thumbnail_url ?? null,
                ] : null,
                'participants' => [
                    [
                        'id' => $conversation->user1->id,
                        'username' => $conversation->user1->username,
                        'avatar' => $conversation->user1->profile->avatar_url ?? null,
                    ],
                    [
                        'id' => $conversation->user2->id,
                        'username' => $conversation->user2->username,
                        'avatar' => $conversation->user2->profile->avatar_url ?? null,
                    ],
                ],
                'created_at' => $conversation->created_at->toIso8601String(),
            ]
        ], 201);
    }

    /**
     * Obtenir les messages d'une conversation
     */
    public function getMessages($conversationId, Request $request)
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur fait partie de la conversation
        if ($conversation->user1_id !== $user->id && $conversation->user2_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $messages = Message::with('sender.profile')
            ->where('conversation_id', $conversationId)
            ->orderBy('created_at', 'asc')
            ->paginate(50);

        return response()->json([
            'success' => true,
            'data' => $messages->map(function ($message) {
                return [
                    'id' => $message->id,
                    'conversation_id' => $message->conversation_id,
                    'sender' => [
                        'id' => $message->sender->id,
                        'username' => $message->sender->username,
                        'avatar' => $message->sender->profile->avatar_url ?? null,
                    ],
                    'content' => $message->content,
                    'type' => $message->type,
                    'is_read' => $message->is_read,
                    'read_at' => $message->read_at?->toIso8601String(),
                    'created_at' => $message->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'total' => $messages->total(),
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
            ]
        ]);
    }

    /**
     * Envoyer un message
     */
    public function sendMessage(Request $request, $conversationId)
    {
        $validator = Validator::make($request->all(), [
            'content' => 'required|string|max:5000',
            'type' => 'nullable|in:text,image,offer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur fait partie de la conversation
        if ($conversation->user1_id !== $user->id && $conversation->user2_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        DB::beginTransaction();

        try {
            // Créer le message
            $message = Message::create([
                'conversation_id' => $conversationId,
                'sender_id' => $user->id,
                'content' => $request->content,
                'type' => $request->type ?? 'text',
            ]);

            // Mettre à jour la conversation
            $conversation->update([
                'last_message_at' => now(),
            ]);

            DB::commit();

            // Broadcaster le message en temps réel
            broadcast(new MessageSent($message))->toOthers();

            $message->load('sender.profile');

            return response()->json([
                'success' => true,
                'message' => 'Message sent successfully',
                'data' => [
                    'id' => $message->id,
                    'conversation_id' => $message->conversation_id,
                    'sender' => [
                        'id' => $message->sender->id,
                        'username' => $message->sender->username,
                        'avatar' => $message->sender->profile->avatar_url ?? null,
                    ],
                    'content' => $message->content,
                    'type' => $message->type,
                    'is_read' => $message->is_read,
                    'created_at' => $message->created_at->toIso8601String(),
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to send message',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Marquer les messages comme lus
     */
    public function markAsRead($conversationId)
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur fait partie de la conversation
        if ($conversation->user1_id !== $user->id && $conversation->user2_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        // Récupérer les IDs des messages non lus
        $messageIds = Message::where('conversation_id', $conversationId)
            ->where('sender_id', '!=', $user->id)
            ->where('is_read', false)
            ->pluck('id')
            ->toArray();

        if (empty($messageIds)) {
            return response()->json([
                'success' => true,
                'message' => 'No unread messages'
            ]);
        }

        // Marquer comme lus
        Message::whereIn('id', $messageIds)->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        // Broadcaster l'événement
        broadcast(new MessageRead($conversationId, $messageIds, $user->id))->toOthers();

        return response()->json([
            'success' => true,
            'message' => 'Messages marked as read',
            'data' => [
                'count' => count($messageIds)
            ]
        ]);
    }

    /**
     * Indiquer que l'utilisateur est en train de taper
     */
    public function typing($conversationId)
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur fait partie de la conversation
        if ($conversation->user1_id !== $user->id && $conversation->user2_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        // Broadcaster l'événement
        broadcast(new UserTyping($conversationId, $user->id, $user->username, true))->toOthers();

        return response()->json([
            'success' => true,
            'message' => 'Typing event sent'
        ]);
    }

    /**
     * Supprimer une conversation
     */
    public function deleteConversation($conversationId)
    {
        $conversation = Conversation::find($conversationId);

        if (!$conversation) {
            return response()->json([
                'success' => false,
                'message' => 'Conversation not found'
            ], 404);
        }

        $user = auth('api')->user();

        // Vérifier que l'utilisateur fait partie de la conversation
        if ($conversation->user1_id !== $user->id && $conversation->user2_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        try {
            $conversation->delete();

            return response()->json([
                'success' => true,
                'message' => 'Conversation deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete conversation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir le nombre de messages non lus
     */
    public function unreadCount()
    {
        $user = auth('api')->user();

        $count = Message::whereHas('conversation', function ($query) use ($user) {
            $query->where('user1_id', $user->id)
                  ->orWhere('user2_id', $user->id);
        })
        ->where('sender_id', '!=', $user->id)
        ->where('is_read', false)
        ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'unread_count' => $count
            ]
        ]);
    }
}