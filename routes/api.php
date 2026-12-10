<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\HeatmapController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\GoogleAuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MyReportController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ReportCommentController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportFollowController;
use App\Http\Controllers\Api\V1\ReportUpvoteController;
use App\Http\Controllers\Api\V1\Staff\ReportAssignmentController;
use App\Http\Controllers\Api\V1\Staff\ReportController as StaffReportController;
use App\Http\Controllers\Api\V1\Staff\ReportResolutionController;
use App\Http\Controllers\Api\V1\Staff\ReportStatusController;
use App\Http\Controllers\Api\V1\Staff\UserController as StaffUserController;
use App\Http\Controllers\Api\V1\StatsController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::get('/stats', StatsController::class)->name('stats');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/nearby', [ReportController::class, 'nearby'])->name('reports.nearby');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->whereNumber('report')->name('reports.show');
    Route::post('/reports', [ReportController::class, 'store'])->middleware('auth:sanctum')->name('reports.store');
    Route::get('/reports/{report}/comments', [ReportCommentController::class, 'index'])->whereNumber('report')->name('reports.comments.index');

    Route::middleware(['auth:sanctum', 'active'])->whereNumber('report')->group(function () {
        Route::post('/reports/{report}/upvote', [ReportUpvoteController::class, 'store'])->name('reports.upvote.store');
        Route::delete('/reports/{report}/upvote', [ReportUpvoteController::class, 'destroy'])->name('reports.upvote.destroy');
        Route::post('/reports/{report}/follow', [ReportFollowController::class, 'store'])->name('reports.follow.store');
        Route::delete('/reports/{report}/follow', [ReportFollowController::class, 'destroy'])->name('reports.follow.destroy');
        Route::post('/reports/{report}/comments', [ReportCommentController::class, 'store'])->name('reports.comments.store');
    });

    // The signed-in user's own data (guest → 401, inactive → 403).
    Route::prefix('me')->name('me.')->middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/reports', [MyReportController::class, 'index'])->name('reports.index');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    });

    // City staff panel: officers and admins (guest → 401, inactive or resident → 403).
    Route::prefix('staff')->name('staff.')->middleware(['auth:sanctum', 'role:officer,admin'])->group(function () {
        Route::get('/reports', [StaffReportController::class, 'index'])->name('reports.index');
        Route::patch('/reports/{report}/status', [ReportStatusController::class, 'update'])->name('reports.status.update');
        Route::post('/reports/{report}/assign', [ReportAssignmentController::class, 'store'])->name('reports.assign');
        Route::post('/reports/{report}/resolve', [ReportResolutionController::class, 'store'])->name('reports.resolve');
        Route::get('/users', [StaffUserController::class, 'index'])->name('users.index');
    });

    // Admin panel: admins only (guest → 401, inactive, resident or officer → 403).
    Route::prefix('admin')->name('admin.')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}', [AdminUserController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [AdminCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::get('/stats/heatmap', HeatmapController::class)->name('stats.heatmap');
    });

    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function () {
        Route::post('/register', 'register')->name('register');
        Route::post('/login', 'login')->middleware('throttle:login')->name('login');
        Route::post('/logout', 'logout')->middleware('auth:sanctum')->name('logout');
        Route::get('/me', 'me')->middleware(['auth:sanctum', 'active'])->name('me');
    });

    Route::prefix('auth')->name('auth.')->controller(PasswordResetController::class)->middleware('throttle:password-reset')->group(function () {
        Route::post('/forgot-password', 'forgot')->name('password.forgot');
        Route::post('/reset-password', 'reset')->name('password.reset');
    });

    // Full-page browser redirects (the callback comes from Google, without an SPA Origin/Referer), so they
    // always start the session themselves instead of relying on Sanctum's stateful-domain detection.
    Route::prefix('auth/google')->name('auth.google.')->controller(GoogleAuthController::class)
        ->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
        ->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class])
        ->group(function () {
            Route::get('/redirect', 'redirect')->name('redirect');
            Route::get('/callback', 'callback')->name('callback');
        });
});
