protected $middlewareAliases = [
    // ... autres middlewares
    'jwt.verify' => \App\Http\Middleware\JwtMiddleware::class,

];

protected $middlewareAliases = [
    // ... autres middlewares
    'admin' => \App\Http\Middleware\AdminMiddleware::class,
];