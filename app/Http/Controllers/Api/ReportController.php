<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ReportController extends Controller
{
    /**
     * Signaler un produit, utilisateur ou message
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reportable_type' => 'required|in:product,user,message',
            'reportable_id' => 'required|integer',
            'reason' => 'required|string|in:spam,inappropriate,scam,counterfeit,harassment,other',
            'description' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = auth('api')->user();

        // Mapper le type
        $modelMap = [
            'product' => \App\Models\Product::class,
            'user' => \App\Models\User::class,
            'message' => \App\Models\Message::class,
        ];

        $reportableType = $modelMap[$request->reportable_type];

        // Vérifier que l'élément existe
        $reportable = $reportableType::find($request->reportable_id);

        if (!$reportable) {
            return response()->json([
                'success' => false,
                'message' => ucfirst($request->reportable_type) . ' not found'
            ], 404);
        }

        // Empêcher de signaler son propre contenu
        if ($request->reportable_type === 'product' && $reportable->user_id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot report your own product'
            ], 400);
        }

        if ($request->reportable_type === 'user' && $reportable->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot report yourself'
            ], 400);
        }

        // Vérifier si l'utilisateur a déjà signalé cet élément
        $existingReport = Report::where('reporter_id', $user->id)
            ->where('reportable_type', $reportableType)
            ->where('reportable_id', $request->reportable_id)
            ->exists();

        if ($existingReport) {
            return response()->json([
                'success' => false,
                'message' => 'You have already reported this ' . $request->reportable_type
            ], 400);
        }

        try {
            $report = Report::create([
                'reporter_id' => $user->id,
                'reportable_type' => $reportableType,
                'reportable_id' => $request->reportable_id,
                'reason' => $request->reason,
                'description' => $request->description,
                'status' => 'pending',
            ]);

            // TODO: Notifier les modérateurs

            return response()->json([
                'success' => true,
                'message' => 'Report submitted successfully. Our team will review it.',
                'data' => [
                    'id' => $report->id,
                    'reportable_type' => $request->reportable_type,
                    'reason' => $report->reason,
                    'status' => $report->status,
                    'created_at' => $report->created_at->toIso8601String(),
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Obtenir mes signalements
     */
    public function myReports()
    {
        $user = auth('api')->user();

        $reports = Report::with('reportable')
            ->where('reporter_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $reports->map(function ($report) {
                $reportableType = class_basename($report->reportable_type);

                return [
                    'id' => $report->id,
                    'reportable_type' => strtolower($reportableType),
                    'reportable_id' => $report->reportable_id,
                    'reason' => $report->reason,
                    'description' => $report->description,
                    'status' => $report->status,
                    'created_at' => $report->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'total' => $reports->total(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
            ]
        ]);
    }

    /**
     * Obtenir tous les signalements (Admin uniquement)
     */
    public function index(Request $request)
    {
        $user = auth('api')->user();

        if ($user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $query = Report::with(['reporter.profile', 'reportable']);

        // Filtrer par statut
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Filtrer par type
        if ($request->has('type')) {
            $modelMap = [
                'product' => \App\Models\Product::class,
                'user' => \App\Models\User::class,
                'message' => \App\Models\Message::class,
            ];

            if (isset($modelMap[$request->type])) {
                $query->where('reportable_type', $modelMap[$request->type]);
            }
        }

        $reports = $query->orderBy('created_at', 'desc')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $reports->map(function ($report) {
                $reportableType = class_basename($report->reportable_type);

                return [
                    'id' => $report->id,
                    'reporter' => [
                        'id' => $report->reporter->id,
                        'username' => $report->reporter->username,
                    ],
                    'reportable_type' => strtolower($reportableType),
                    'reportable_id' => $report->reportable_id,
                    'reason' => $report->reason,
                    'description' => $report->description,
                    'status' => $report->status,
                    'created_at' => $report->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'total' => $reports->total(),
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
            ]
        ]);
    }

    /**
     * Mettre à jour le statut d'un signalement (Admin uniquement)
     */
    public function updateStatus(Request $request, $reportId)
    {
        $user = auth('api')->user();

        if ($user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,reviewed,resolved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $report = Report::find($reportId);

        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Report not found'
            ], 404);
        }

        try {
            $report->update(['status' => $request->status]);

            // Si le signalement est résolu, prendre des mesures
            if ($request->status === 'resolved') {
                $this->handleResolvedReport($report);
            }

            return response()->json([
                'success' => true,
                'message' => 'Report status updated successfully',
                'data' => [
                    'id' => $report->id,
                    'status' => $report->status,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update report status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Gérer un signalement résolu
     */
    private function handleResolvedReport(Report $report)
    {
        // Selon le type de signalement et la raison, prendre des mesures
        switch (class_basename($report->reportable_type)) {
            case 'Product':
                // Désactiver le produit si nécessaire
                if (in_array($report->reason, ['spam', 'scam', 'counterfeit'])) {
                    $report->reportable->update(['status' => 'archived']);
                }
                break;

            case 'User':
                // Suspendre l'utilisateur si nécessaire
                if (in_array($report->reason, ['spam', 'scam', 'harassment'])) {
                    // TODO: Implémenter la suspension d'utilisateur
                    // $report->reportable->update(['is_active' => false]);
                }
                break;

            case 'Message':
                // Supprimer le message si nécessaire
                if (in_array($report->reason, ['spam', 'harassment', 'inappropriate'])) {
                    // $report->reportable->delete();
                }
                break;
        }
    }

    /**
     * Bloquer un utilisateur
     */
    public function blockUser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $currentUser = auth('api')->user();
        $userToBlock = User::find($request->user_id);

        // Ne pas se bloquer soi-même
        if ($currentUser->id === $userToBlock->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot block yourself'
            ], 400);
        }

        // Vérifier si déjà bloqué
        $exists = \App\Models\BlockedUser::where('blocker_id', $currentUser->id)
            ->where('blocked_id', $userToBlock->id)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'User is already blocked'
            ], 400);
        }

        try {
            \App\Models\BlockedUser::create([
                'blocker_id' => $currentUser->id,
                'blocked_id' => $userToBlock->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'User blocked successfully'
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to block user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Débloquer un utilisateur
     */
    public function unblockUser($userId)
    {
        $currentUser = auth('api')->user();

        $blockedUser = \App\Models\BlockedUser::where('blocker_id', $currentUser->id)
            ->where('blocked_id', $userId)
            ->first();

        if (!$blockedUser) {
            return response()->json([
                'success' => false,
                'message' => 'User is not blocked'
            ], 404);
        }

        try {
            $blockedUser->delete();

            return response()->json([
                'success' => true,
                'message' => 'User unblocked successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to unblock user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Liste des utilisateurs bloqués
     */
    public function blockedUsers()
    {
        $user = auth('api')->user();

        $blockedUsers = \App\Models\BlockedUser::with('blocked.profile')
            ->where('blocker_id', $user->id)
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $blockedUsers->map(function ($block) {
                return [
                    'id' => $block->blocked->id,
                    'username' => $block->blocked->username,
                    'avatar' => $block->blocked->profile->avatar_url ?? null,
                    'blocked_at' => $block->created_at->toIso8601String(),
                ];
            }),
            'meta' => [
                'total' => $blockedUsers->total(),
                'current_page' => $blockedUsers->currentPage(),
                'last_page' => $blockedUsers->lastPage(),
            ]
        ]);
    }
}