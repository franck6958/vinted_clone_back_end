<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\PasswordController;
use App\Http\Controllers\Api\Auth\VerificationController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\FollowController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\UserAddressController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ShippingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\Admin\DashboardController;


/*
|--------------------------------------------------------------------------
| API Routes - Version 1
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    
    /*
    |--------------------------------------------------------------------------
    | Public Routes (No Authentication Required)
    |--------------------------------------------------------------------------
    */
    Route::prefix('auth')->group(function () {
        // Authentication
        Route::post('register', [RegisterController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        
        // Password Reset
        Route::post('forgot-password', [PasswordController::class, 'forgotPassword']);
        Route::post('reset-password', [PasswordController::class, 'resetPassword']);
    });

    /*
    |--------------------------------------------------------------------------
    | Protected Routes (Authentication Required)
    |--------------------------------------------------------------------------
    */
    Route::middleware('auth:api')->group(function () {
        
        // Auth Management
        Route::prefix('auth')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::post('refresh', [AuthController::class, 'refresh']);
            Route::get('me', [AuthController::class, 'me']);
            Route::post('change-password', [PasswordController::class, 'changePassword']);
        });

        // Email/Phone Verification
        Route::prefix('verification')->group(function () {
            Route::post('verify-email', [VerificationController::class, 'verifyEmail']);
            Route::post('verify-phone', [VerificationController::class, 'verifyPhone']);
            Route::post('resend-code', [VerificationController::class, 'resendCode']);
        });

        // TODO: Ajouter les autres routes (Products, Orders, etc.)
    });


    /*
    |--------------------------------------------------------------------------
    | Product Routes
    |--------------------------------------------------------------------------
    */
    
    // Routes publiques (sans auth)
    Route::prefix('products')->group(function () {
        Route::get('/', [ProductController::class, 'index']); // Liste des produits
        Route::get('/{id}', [ProductController::class, 'show']); // Détails produit
    });

    // Routes protégées (avec auth)
    Route::middleware('auth:api')->group(function () {
        
        Route::prefix('products')->group(function () {
            // CRUD
            Route::post('/', [ProductController::class, 'store']); // Créer produit
            Route::put('/{id}', [ProductController::class, 'update']); // Modifier produit
            Route::delete('/{id}', [ProductController::class, 'destroy']); // Supprimer produit
            
            // Mes produits
            Route::get('/my/products', [ProductController::class, 'myProducts']);
            
            // Gestion des images
            Route::post('/{id}/images', [ProductController::class, 'addImages']);
            Route::delete('/{productId}/images/{imageId}', [ProductController::class, 'deleteImage']);
            Route::put('/{productId}/images/{imageId}/primary', [ProductController::class, 'setPrimaryImage']);
        });
    });

     /*
    |--------------------------------------------------------------------------
    | Public Routes
    |--------------------------------------------------------------------------
    */
    
    // Categories
    Route::prefix('categories')->group(function () {
        Route::get('/', [CategoryController::class, 'index']);
        Route::get('/{id}', [CategoryController::class, 'show']);
        Route::get('/{id}/products', [CategoryController::class, 'products']);
    });

    // Search
    Route::prefix('search')->group(function () {
        Route::get('/global', [SearchController::class, 'global']);
        Route::get('/products', [SearchController::class, 'products']);
        Route::get('/suggestions', [SearchController::class, 'suggestions']);
        Route::get('/popular', [SearchController::class, 'popular']);
        Route::get('/similar/{productId}', [SearchController::class, 'similar']);
    });

    // Public user profiles
    Route::get('users/{id}/followers', [FollowController::class, 'followers']);
    Route::get('users/{id}/following', [FollowController::class, 'following']);

    /*
    |--------------------------------------------------------------------------
    | Protected Routes (Auth Required)
    |--------------------------------------------------------------------------
    */
    
    Route::middleware('auth:api')->group(function () {
        
        // Favorites
        Route::prefix('favorites')->group(function () {
            Route::get('/', [FavoriteController::class, 'index']); // Mes favoris
            Route::get('/count', [FavoriteController::class, 'count']); // Nombre de favoris
            Route::post('/{productId}', [FavoriteController::class, 'store']); // Ajouter
            Route::delete('/{productId}', [FavoriteController::class, 'destroy']); // Retirer
            Route::get('/{productId}/check', [FavoriteController::class, 'check']); // Vérifier
        });

        // Follow System
        Route::prefix('follow')->group(function () {
            Route::get('/following', [FollowController::class, 'myFollowing']); // Mes abonnements
            Route::get('/followers', [FollowController::class, 'myFollowers']); // Mes abonnés
            Route::post('/{userId}', [FollowController::class, 'store']); // Suivre
            Route::delete('/{userId}', [FollowController::class, 'destroy']); // Ne plus suivre
            Route::get('/{userId}/check', [FollowController::class, 'check']); // Vérifier
        });

        // User Addresses
        Route::prefix('addresses')->group(function () {
            Route::get('/', [UserAddressController::class, 'index']); // Liste des adresses
            Route::post('/', [UserAddressController::class, 'store']); // Créer une adresse
            Route::get('/{id}', [UserAddressController::class, 'show']); // Détails d'une adresse
            Route::put('/{id}', [UserAddressController::class, 'update']); // Modifier une adresse
            Route::delete('/{id}', [UserAddressController::class, 'destroy']); // Supprimer une adresse
            Route::post('/{id}/set-default', [UserAddressController::class, 'setDefault']); // Définir par défaut
        });
    });

     /*
    |--------------------------------------------------------------------------
    | Webhook Routes (Public - No Auth)
    |--------------------------------------------------------------------------
    */
    Route::post('webhooks/chariow', [WebhookController::class, 'handleChariowWebhook']);

    /*
    |--------------------------------------------------------------------------
    | Order Routes (Protected)
    |--------------------------------------------------------------------------
    */
    Route::middleware('auth:api')->group(function () {
        
        Route::prefix('orders')->group(function () {
            // Créer une commande
            Route::post('/', [OrderController::class, 'store']);
            
            // Mes commandes et ventes
            Route::get('/my-orders', [OrderController::class, 'myOrders']);
            Route::get('/my-sales', [OrderController::class, 'mySales']);
            Route::get('/sales-stats', [OrderController::class, 'salesStats']);
            
            // Détails d'une commande
            Route::get('/{orderId}', [OrderController::class, 'show']);
            
            // Paiement
            Route::post('/{orderId}/payment', [OrderController::class, 'initiatePayment']);
            
            // Actions sur commande
            Route::post('/{orderId}/cancel', [OrderController::class, 'cancel']);
            Route::post('/{orderId}/confirm-delivery', [OrderController::class, 'confirmDelivery']);
        });
    });

    Route::prefix('v1')->middleware('auth:api')->group(function () {
    
    /*
    |--------------------------------------------------------------------------
    | Messaging Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('messages')->group(function () {
        // Conversations
        Route::get('/conversations', [MessageController::class, 'conversations']);
        Route::post('/conversations', [MessageController::class, 'createOrGetConversation']);
        Route::delete('/conversations/{conversationId}', [MessageController::class, 'deleteConversation']);
        
        // Messages
        Route::get('/conversations/{conversationId}/messages', [MessageController::class, 'getMessages']);
        Route::post('/conversations/{conversationId}/messages', [MessageController::class, 'sendMessage']);
        Route::post('/conversations/{conversationId}/read', [MessageController::class, 'markAsRead']);
        Route::post('/conversations/{conversationId}/typing', [MessageController::class, 'typing']);
        
        // Unread count
        Route::get('/unread-count', [MessageController::class, 'unreadCount']);
    });

    /*
    |--------------------------------------------------------------------------
    | Notification Routes
    |--------------------------------------------------------------------------
    */
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/{notificationId}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::delete('/{notificationId}', [NotificationController::class, 'destroy']);
    });
});

// Route pour l'authentification broadcasting
Broadcast::routes(['middleware' => ['auth:api']]);

/*
    |--------------------------------------------------------------------------
    | Public Routes
    |--------------------------------------------------------------------------
    */
    
    // Avis publics
    Route::get('users/{userId}/reviews', [ReviewController::class, 'getUserReviews']);
    
    // Méthodes d'expédition
    Route::get('shipping/methods', [ShippingController::class, 'getMethods']);
    
    // Tracking public
    Route::get('shipping/track/{trackingNumber}', [ShippingController::class, 'trackShipment']);

    /*
    |--------------------------------------------------------------------------
    | Protected Routes (Auth Required)
    |--------------------------------------------------------------------------
    */
    
    Route::middleware('auth:api')->group(function () {
        
        // ========== REVIEWS ==========
        Route::prefix('reviews')->group(function () {
            Route::post('/', [ReviewController::class, 'store']); // Créer un avis
            Route::get('/my-reviews', [ReviewController::class, 'myReviews']); // Mes avis donnés
            Route::get('/orders/{orderId}/can-review', [ReviewController::class, 'canReview']); // Puis-je noter ?
            Route::delete('/{reviewId}', [ReviewController::class, 'destroy']); // Supprimer (admin)
        });

        // ========== SHIPPING ==========
        Route::prefix('shipping')->group(function () {
            Route::post('/orders/{orderId}/shipment', [ShippingController::class, 'createShipment']); // Créer expédition
            Route::put('/shipments/{shipmentId}/status', [ShippingController::class, 'updateShipmentStatus']); // MAJ statut
            Route::get('/orders/{orderId}/shipment', [ShippingController::class, 'getShipmentDetails']); // Détails
        });

        // ========== REPORTING ==========
        Route::prefix('reports')->group(function () {
            Route::post('/', [ReportController::class, 'store']); // Signaler
            Route::get('/my-reports', [ReportController::class, 'myReports']); // Mes signalements
            
            // Admin uniquement
            Route::get('/', [ReportController::class, 'index']); // Tous les signalements
            Route::put('/{reportId}/status', [ReportController::class, 'updateStatus']); // MAJ statut
        });

        // ========== BLOCK USERS ==========
        Route::prefix('blocked-users')->group(function () {
            Route::get('/', [ReportController::class, 'blockedUsers']); // Liste
            Route::post('/', [ReportController::class, 'blockUser']); // Bloquer
            Route::delete('/{userId}', [ReportController::class, 'unblockUser']); // Débloquer
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Admin Dashboard Routes (Protected + Admin Only)
    |--------------------------------------------------------------------------
    */
    Route::prefix('admin')->middleware(['auth:api', 'admin'])->group(function () {
        
        // Dashboard Stats
        Route::get('/dashboard/stats', [DashboardController::class, 'getStats']);
        Route::get('/dashboard/revenue-chart', [DashboardController::class, 'getRevenueChart']);
        Route::get('/dashboard/top-products', [DashboardController::class, 'getTopProducts']);
        Route::get('/dashboard/top-sellers', [DashboardController::class, 'getTopSellers']);
        Route::get('/dashboard/category-stats', [DashboardController::class, 'getCategoryStats']);
        Route::get('/dashboard/recent-orders', [DashboardController::class, 'getRecentOrders']);
        Route::get('/dashboard/recent-users', [DashboardController::class, 'getRecentUsers']);
        Route::get('/dashboard/pending-reports', [DashboardController::class, 'getPendingReports']);
        Route::get('/dashboard/realtime-activity', [DashboardController::class, 'getRealtimeActivity']);
        
    });
});