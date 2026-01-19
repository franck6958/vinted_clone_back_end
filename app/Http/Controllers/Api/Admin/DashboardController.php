<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Product;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\Review;
use App\Models\Report;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Obtenir les statistiques générales du dashboard
     */
    public function getStats()
    {
        $stats = [
            // Users Stats
            'users' => [
                'total' => User::count(),
                'active' => User::where('is_active', true)->count(),
                'verified' => User::where('is_verified', true)->count(),
                'new_this_month' => User::whereMonth('created_at', now()->month)->count(),
                'growth_percentage' => $this->calculateGrowthPercentage(User::class),
            ],

            // Products Stats
            'products' => [
                'total' => Product::count(),
                'active' => Product::where('status', 'active')->count(),
                'sold' => Product::where('status', 'sold')->count(),
                'featured' => Product::where('is_featured', true)->count(),
                'new_this_month' => Product::whereMonth('created_at', now()->month)->count(),
                'growth_percentage' => $this->calculateGrowthPercentage(Product::class),
            ],

            // Orders Stats
            'orders' => [
                'total' => Order::count(),
                'pending' => Order::where('status', 'pending')->count(),
                'completed' => Order::where('status', 'completed')->count(),
                'cancelled' => Order::where('status', 'cancelled')->count(),
                'refunded' => Order::where('status', 'refunded')->count(),
                'this_month' => Order::whereMonth('created_at', now()->month)->count(),
                'growth_percentage' => $this->calculateGrowthPercentage(Order::class),
            ],

            // Revenue Stats
            'revenue' => [
                'total' => Order::where('status', 'completed')->sum('total'),
                'this_month' => Order::where('status', 'completed')
                    ->whereMonth('created_at', now()->month)
                    ->sum('total'),
                'service_fees' => Order::where('status', 'completed')->sum('service_fee'),
                'average_order_value' => Order::where('status', 'completed')->avg('total'),
                'growth_percentage' => $this->calculateRevenueGrowth(),
            ],

            // Reviews Stats
            'reviews' => [
                'total' => Review::count(),
                'average_rating' => round(Review::avg('rating'), 2),
                'five_star' => Review::where('rating', 5)->count(),
                'one_star' => Review::where('rating', 1)->count(),
            ],

            // Reports Stats
            'reports' => [
                'total' => Report::count(),
                'pending' => Report::where('status', 'pending')->count(),
                'resolved' => Report::where('status', 'resolved')->count(),
                'rejected' => Report::where('status', 'rejected')->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $stats
        ]);
    }

    /**
     * Obtenir les graphiques de revenus
     */
    public function getRevenueChart(Request $request)
    {
        $period = $request->get('period', 'month'); // day, week, month, year

        $data = match($period) {
            'day' => $this->getRevenueByDay(),
            'week' => $this->getRevenueByWeek(),
            'year' => $this->getRevenueByYear(),
            default => $this->getRevenueByMonth(),
        };

        return response()->json([
            'success' => true,
            'data' => $data
        ]);
    }

    /**
     * Obtenir les produits les plus vendus
     */
    public function getTopProducts(Request $request)
    {
        $limit = $request->get('limit', 10);

        $products = Product::withCount('orderItems')
            ->with(['category', 'brand', 'primaryImage'])
            ->orderBy('order_items_count', 'desc')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $products->map(function ($product) {
                return [
                    'id' => $product->id,
                    'title' => $product->title,
                    'price' => $product->price,
                    'sales_count' => $product->order_items_count,
                    'category' => $product->category->name,
                    'brand' => $product->brand?->name,
                    'image' => $product->primaryImage?->thumbnail_url,
                    'total_revenue' => $product->price * $product->order_items_count,
                ];
            })
        ]);
    }

    /**
     * Obtenir les meilleurs vendeurs
     */
    public function getTopSellers(Request $request)
    {
        $limit = $request->get('limit', 10);

        $sellers = User::withCount(['sellerOrders as completed_sales' => function ($query) {
            $query->where('status', 'completed');
        }])
        ->with('profile')
        ->having('completed_sales', '>', 0)
        ->orderBy('completed_sales', 'desc')
        ->limit($limit)
        ->get();

        return response()->json([
            'success' => true,
            'data' => $sellers->map(function ($seller) {
                $totalRevenue = Order::where('seller_id', $seller->id)
                    ->where('status', 'completed')
                    ->sum('subtotal');

                return [
                    'id' => $seller->id,
                    'username' => $seller->username,
                    'full_name' => $seller->profile->full_name,
                    'avatar' => $seller->profile->avatar_url,
                    'sales_count' => $seller->completed_sales,
                    'total_revenue' => $totalRevenue,
                    'rating' => $seller->profile->rating,
                ];
            })
        ]);
    }

    /**
     * Obtenir les catégories les plus populaires
     */
    public function getCategoryStats()
    {
        $categories = DB::table('categories')
            ->select(
                'categories.id',
                'categories.name',
                DB::raw('COUNT(products.id) as products_count'),
                DB::raw('COUNT(DISTINCT order_items.order_id) as orders_count'),
                DB::raw('COALESCE(SUM(order_items.price * order_items.quantity), 0) as total_revenue')
            )
            ->leftJoin('products', 'categories.id', '=', 'products.category_id')
            ->leftJoin('order_items', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('orders', function($join) {
                $join->on('order_items.order_id', '=', 'orders.id')
                     ->where('orders.status', '=', 'completed');
            })
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('total_revenue', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $categories
        ]);
    }

    /**
     * Obtenir les commandes récentes
     */
    public function getRecentOrders(Request $request)
    {
        $limit = $request->get('limit', 10);

        $orders = Order::with([
            'buyer.profile',
            'seller.profile',
            'items.product.primaryImage',
            'payment'
        ])
        ->orderBy('created_at', 'desc')
        ->limit($limit)
        ->get();

        return response()->json([
            'success' => true,
            'data' => $orders->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'buyer' => [
                        'id' => $order->buyer->id,
                        'username' => $order->buyer->username,
                        'avatar' => $order->buyer->profile->avatar_url,
                    ],
                    'seller' => [
                        'id' => $order->seller->id,
                        'username' => $order->seller->username,
                        'avatar' => $order->seller->profile->avatar_url,
                    ],
                    'items' => $order->items->map(function ($item) {
                        return [
                            'product_title' => $item->product->title,
                            'product_image' => $item->product->primaryImage?->thumbnail_url,
                            'price' => $item->price,
                            'quantity' => $item->quantity,
                        ];
                    }),
                    'total' => $order->total,
                    'status' => $order->status,
                    'payment_status' => $order->payment?->status,
                    'created_at' => $order->created_at->toIso8601String(),
                ];
            })
        ]);
    }

    /**
     * Obtenir les utilisateurs récents
     */
    public function getRecentUsers(Request $request)
    {
        $limit = $request->get('limit', 10);

        $users = User::with('profile')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $users->map(function ($user) {
                return [
                    'id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'full_name' => $user->profile->full_name,
                    'avatar' => $user->profile->avatar_url,
                    'is_verified' => $user->is_verified,
                    'is_active' => $user->is_active,
                    'created_at' => $user->created_at->diffForHumans(),
                ];
            })
        ]);
    }

    /**
     * Obtenir les rapports en attente
     */
    public function getPendingReports()
    {
        $reports = Report::with(['reporter.profile', 'reportable'])
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $reports->map(function ($report) {
                return [
                    'id' => $report->id,
                    'reporter' => [
                        'id' => $report->reporter->id,
                        'username' => $report->reporter->username,
                    ],
                    'reportable_type' => class_basename($report->reportable_type),
                    'reportable_id' => $report->reportable_id,
                    'reason' => $report->reason,
                    'description' => $report->description,
                    'status' => $report->status,
                    'created_at' => $report->created_at->diffForHumans(),
                ];
            })
        ]);
    }

    /**
     * Obtenir l'activité en temps réel
     */
    public function getRealtimeActivity()
    {
        $activities = collect([]);

        // Nouvelles commandes (dernières 24h)
        $recentOrders = Order::with(['buyer', 'items.product'])
            ->where('created_at', '>=', now()->subDay())
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($order) {
                return [
                    'type' => 'order',
                    'icon' => 'shopping_cart',
                    'message' => "{$order->buyer->username} placed an order",
                    'details' => "{$order->items->count()} item(s) - {$order->total} FCFA",
                    'timestamp' => $order->created_at->diffForHumans(),
                ];
            });

        // Nouveaux produits (dernières 24h)
        $recentProducts = Product::with(['user'])
            ->where('created_at', '>=', now()->subDay())
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($product) {
                return [
                    'type' => 'product',
                    'icon' => 'inventory',
                    'message' => "{$product->user->username} listed a new product",
                    'details' => "{$product->title} - {$product->price} FCFA",
                    'timestamp' => $product->created_at->diffForHumans(),
                ];
            });

        // Nouveaux utilisateurs (dernières 24h)
        $recentUsers = User::where('created_at', '>=', now()->subDay())
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($user) {
                return [
                    'type' => 'user',
                    'icon' => 'person_add',
                    'message' => "New user registered",
                    'details' => "@{$user->username}",
                    'timestamp' => $user->created_at->diffForHumans(),
                ];
            });

        $activities = $activities
            ->merge($recentOrders)
            ->merge($recentProducts)
            ->merge($recentUsers)
            ->sortByDesc('timestamp')
            ->take(15)
            ->values();

        return response()->json([
            'success' => true,
            'data' => $activities
        ]);
    }

    /**
     * Calculer le pourcentage de croissance
     */
    private function calculateGrowthPercentage($model)
    {
        $thisMonth = $model::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        $lastMonth = $model::whereMonth('created_at', now()->subMonth()->month)
            ->whereYear('created_at', now()->subMonth()->year)
            ->count();

        if ($lastMonth == 0) {
            return $thisMonth > 0 ? 100 : 0;
        }

        return round((($thisMonth - $lastMonth) / $lastMonth) * 100, 2);
    }

    /**
     * Calculer la croissance des revenus
     */
    private function calculateRevenueGrowth()
    {
        $thisMonth = Order::where('status', 'completed')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('total');

        $lastMonth = Order::where('status', 'completed')
            ->whereMonth('created_at', now()->subMonth()->month)
            ->whereYear('created_at', now()->subMonth()->year)
            ->sum('total');

        if ($lastMonth == 0) {
            return $thisMonth > 0 ? 100 : 0;
        }

        return round((($thisMonth - $lastMonth) / $lastMonth) * 100, 2);
    }

    /**
     * Revenus par jour (30 derniers jours)
     */
    private function getRevenueByDay()
    {
        $data = Order::where('status', 'completed')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(created_at) as date, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => Carbon::parse($item->date)->format('M d'),
                    'revenue' => (float) $item->revenue,
                    'orders' => $item->orders,
                ];
            });

        return $data;
    }

    /**
     * Revenus par semaine (12 dernières semaines)
     */
    private function getRevenueByWeek()
    {
        $data = Order::where('status', 'completed')
            ->where('created_at', '>=', now()->subWeeks(12))
            ->selectRaw('YEAR(created_at) as year, WEEK(created_at) as week, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('year', 'week')
            ->orderBy('year')
            ->orderBy('week')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => "Week {$item->week}",
                    'revenue' => (float) $item->revenue,
                    'orders' => $item->orders,
                ];
            });

        return $data;
    }

    /**
     * Revenus par mois (12 derniers mois)
     */
    private function getRevenueByMonth()
    {
        $data = Order::where('status', 'completed')
            ->where('created_at', '>=', now()->subMonths(12))
            ->selectRaw('YEAR(created_at) as year, MONTH(created_at) as month, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => Carbon::createFromDate($item->year, $item->month, 1)->format('M Y'),
                    'revenue' => (float) $item->revenue,
                    'orders' => $item->orders,
                ];
            });

        return $data;
    }

    /**
     * Revenus par année
     */
    private function getRevenueByYear()
    {
        $data = Order::where('status', 'completed')
            ->selectRaw('YEAR(created_at) as year, SUM(total) as revenue, COUNT(*) as orders')
            ->groupBy('year')
            ->orderBy('year')
            ->get()
            ->map(function ($item) {
                return [
                    'date' => (string) $item->year,
                    'revenue' => (float) $item->revenue,
                    'orders' => $item->orders,
                ];
            });

        return $data;
    }
}