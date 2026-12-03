<?php

use App\Http\Controllers\Admin as A;
use App\Http\Controllers as C;
use App\Http\Controllers\Auth;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', [C\HomeController::class, 'index'])->name('home');
Route::get('/locale/{locale}', [C\LocaleController::class, 'switch'])->name('locale.switch');
Route::get('/robots.txt', [C\SeoController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [C\SeoController::class, 'sitemap'])->name('sitemap');

// Uploaded images when the hosting does not allow the public/storage symlink.
Route::get('/storage/{path}', [C\PublicFileController::class, 'show'])->where('path', '.*')->name('storage.public');

// Generated original artwork for items without an uploaded image.
Route::get('/covers/course/{course:id}.svg', [C\CoverController::class, 'course'])->name('covers.course');
Route::get('/covers/post/{post:id}.svg', [C\CoverController::class, 'post'])->name('covers.post');
Route::get('/covers/product/{product:id}.svg', [C\CoverController::class, 'product'])->name('covers.product');

// Free course catalog
Route::get('/courses', [C\CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/{course}', [C\CourseController::class, 'show'])->name('courses.show');

// Lesson player (preview lessons are public; others need enrollment)
Route::get('/learn/{course}/{lesson?}', [C\LearnController::class, 'show'])->name('learn.show');

// Protected media (authorization is enforced in the controller)
Route::get('/media/lessons/{lesson}/video', [C\MediaController::class, 'video'])->name('media.video');
Route::get('/media/attachments/{attachment}', [C\MediaController::class, 'attachment'])->name('media.attachment');

// Static pages, contact
Route::get('/p/{page}', [C\PageController::class, 'show'])->name('pages.show');
Route::get('/about', fn () => app(C\PageController::class)->show(Page::where('slug', 'about')->firstOrFail()))->name('about');
Route::get('/privacy', fn () => app(C\PageController::class)->show(Page::where('slug', 'privacy')->firstOrFail()))->name('privacy');
Route::get('/contact', [C\ContactController::class, 'create'])->name('contact');
Route::post('/contact', [C\ContactController::class, 'store'])->middleware('throttle:forms')->name('contact.store');

// Certificate request on WhatsApp for visitors without an account
Route::post('/courses/{course}/certificate/whatsapp', [C\CertificateRequestController::class, 'guest'])->middleware('throttle:forms')->name('certificates.guest');

// Training centres
Route::middleware('feature:centers')->group(function () {
    Route::get('/centers', [C\CenterController::class, 'index'])->name('centers.index');
    Route::get('/centers/{center}', [C\CenterController::class, 'show'])->name('centers.show');
});

// Blog
Route::middleware('feature:blog')->group(function () {
    Route::get('/blog', [C\BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/category/{slug}', [C\BlogController::class, 'index'])->name('blog.category');
    Route::get('/blog/{post}', [C\BlogController::class, 'show'])->name('blog.show');
});

// Library
Route::middleware('feature:library')->group(function () {
    Route::get('/library', [C\LibraryController::class, 'index'])->name('library.index');
    Route::get('/library/{resource}/download', [C\LibraryController::class, 'download'])->name('library.download');
});

// Certificate verification
Route::middleware('feature:verification')->group(function () {
    Route::get('/verify', [C\VerificationController::class, 'index'])->middleware('throttle:verify')->name('verify.index');
    Route::get('/verify/{code}', [C\VerificationController::class, 'show'])->middleware('throttle:verify')->name('verify.show');
});

// Browser tools
Route::middleware('feature:tools')->group(function () {
    Route::get('/tools', [C\ToolController::class, 'index'])->name('tools.index');
    Route::post('/tools/suggest', [C\ToolController::class, 'suggest'])->middleware('throttle:forms')->name('tools.suggest');
    Route::post('/tools/quiz-generator/generate', [C\ToolController::class, 'generateQuiz'])->middleware(['auth', 'throttle:ai'])->name('tools.quiz.generate');
    Route::get('/tools/{tool}', [C\ToolController::class, 'show'])->name('tools.show');
});

// Optional digital store (disabled by default; independent from learning)
// Cart, checkout and orders serve both the store and paid courses (always available).
Route::get('/store/cart', [C\StoreController::class, 'cart'])->name('store.cart');
Route::delete('/store/cart/item/{key}', [C\StoreController::class, 'remove'])->name('store.cart.remove');
Route::post('/store/coupon', [C\StoreController::class, 'coupon'])->middleware('throttle:shop')->name('store.coupon');
Route::get('/store/currency/{currency}', [C\StoreController::class, 'currency'])->name('store.currency');
Route::post('/courses/{course}/buy', [C\StoreController::class, 'buyCourse'])->middleware('throttle:shop')->name('courses.buy');
Route::middleware('auth')->group(function () {
    Route::get('/store/checkout', [C\StoreController::class, 'checkout'])->name('store.checkout');
    Route::post('/store/checkout', [C\StoreController::class, 'place'])->middleware('throttle:checkout')->name('store.place');
    Route::get('/store/account', [C\StoreController::class, 'account'])->name('store.account');
    Route::get('/orders/{order:reference}', [C\StoreController::class, 'order'])->name('store.order');
    Route::post('/orders/{order:reference}/receipt', [C\StoreController::class, 'receipt'])->middleware('throttle:uploads')->name('store.receipt');
    Route::get('/orders/{order:reference}/download/{item?}', [C\StoreController::class, 'download'])->name('store.download');
});

// Digital products store (optional module)
Route::middleware('feature:store')->group(function () {
    Route::get('/store', [C\StoreController::class, 'index'])->name('store.index');
    Route::post('/store/cart/{product}', [C\StoreController::class, 'add'])->middleware('throttle:shop')->name('store.cart.add');
    Route::post('/store/{product}/review', [C\StoreController::class, 'review'])->middleware(['auth', 'throttle:forms'])->name('store.review');
    Route::get('/store/{product}', [C\StoreController::class, 'show'])->name('store.show');
});

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/register', [Auth\RegisterController::class, 'create'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware('throttle:forms');
    Route::get('/login', [Auth\LoginController::class, 'create'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/forgot-password', [Auth\PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordResetController::class, 'email'])->middleware('throttle:forms')->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordResetController::class, 'update'])->middleware('throttle:forms')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [Auth\LoginController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', [Auth\VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [Auth\VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [Auth\VerificationController::class, 'send'])->middleware('throttle:3,1')->name('verification.send');

    // Student area
    Route::get('/dashboard', [C\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [C\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [C\ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [C\ProfileController::class, 'password'])->name('profile.password');

    Route::post('/courses/{course}/enroll', [C\EnrollmentController::class, 'store'])->name('courses.enroll');
    Route::post('/courses/{course}/wishlist', [C\CourseController::class, 'wishlist'])->name('courses.wishlist');
    Route::post('/courses/{course}/review', [C\ReviewController::class, 'store'])->middleware('throttle:forms')->name('courses.review');
    Route::post('/courses/{course}/certificate', [C\CertificateRequestController::class, 'store'])->name('certificates.request');

    Route::post('/learn/{course}/{lesson}/complete', [C\LearnController::class, 'complete'])->name('learn.complete');
    Route::post('/learn/{course}/{lesson}/bookmark', [C\LearnController::class, 'bookmark'])->name('learn.bookmark');
    Route::post('/learn/{course}/{lesson}/quiz', [C\LearnController::class, 'quiz'])->middleware('throttle:20,1')->name('learn.quiz');
});

/*
|--------------------------------------------------------------------------
| Admin dashboard (Arabic RTL). Instructors only see their assigned courses.
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/', [A\DashboardController::class, 'index'])->name('dashboard');

    // Courses & curriculum (admins: all courses; instructors: assigned only — enforced by gate)
    Route::get('courses', [A\CourseController::class, 'index'])->name('courses.index');
    Route::get('courses/create', [A\CourseController::class, 'create'])->middleware('admin')->name('courses.create');
    Route::post('courses', [A\CourseController::class, 'store'])->middleware('admin')->name('courses.store');
    Route::get('courses/{course:id}/edit', [A\CourseController::class, 'edit'])->name('courses.edit');
    Route::put('courses/{course:id}', [A\CourseController::class, 'update'])->name('courses.update');
    Route::post('courses/{course:id}/publish', [A\CourseController::class, 'publish'])->name('courses.publish');
    Route::delete('courses/{course:id}', [A\CourseController::class, 'destroy'])->middleware('admin')->name('courses.destroy');
    Route::get('courses/{course:id}/curriculum', [A\CurriculumController::class, 'show'])->name('courses.curriculum');
    Route::post('courses/{course:id}/sections', [A\CurriculumController::class, 'storeSection'])->name('sections.store');
    Route::put('sections/{section}', [A\CurriculumController::class, 'updateSection'])->name('sections.update');
    Route::delete('sections/{section}', [A\CurriculumController::class, 'destroySection'])->name('sections.destroy');
    Route::post('sections/{section}/move', [A\CurriculumController::class, 'moveSection'])->name('sections.move');
    Route::get('courses/{course:id}/enrollments', [A\EnrollmentController::class, 'index'])->name('courses.enrollments');

    Route::get('sections/{section}/lessons/create', [A\LessonController::class, 'create'])->name('lessons.create');
    Route::post('sections/{section}/lessons', [A\LessonController::class, 'store'])->name('lessons.store');
    Route::get('lessons/{lesson}/edit', [A\LessonController::class, 'edit'])->name('lessons.edit');
    Route::put('lessons/{lesson}', [A\LessonController::class, 'update'])->name('lessons.update');
    Route::delete('lessons/{lesson}', [A\LessonController::class, 'destroy'])->name('lessons.destroy');
    Route::post('lessons/{lesson}/move', [A\LessonController::class, 'move'])->name('lessons.move');
    Route::post('lessons/{lesson}/attachments', [A\LessonController::class, 'storeAttachment'])->name('lessons.attachments.store');
    Route::delete('attachments/{attachment}', [A\LessonController::class, 'destroyAttachment'])->name('attachments.destroy');
    Route::delete('lessons/{lesson}/video', [A\LessonController::class, 'destroyVideo'])->name('lessons.video.destroy');

    // Resumable chunked video upload
    Route::middleware('throttle:uploads')->group(function () {
        Route::post('lessons/{lesson}/uploads', [A\VideoUploadController::class, 'start'])->name('uploads.start');
        Route::post('uploads/{upload}/chunk', [A\VideoUploadController::class, 'chunk'])->name('uploads.chunk');
        Route::get('uploads/{upload}', [A\VideoUploadController::class, 'status'])->name('uploads.status');
        Route::post('uploads/{upload}/complete', [A\VideoUploadController::class, 'complete'])->name('uploads.complete');
        Route::delete('uploads/{upload}', [A\VideoUploadController::class, 'cancel'])->name('uploads.cancel');
    });

    // Quizzes
    Route::get('lessons/{lesson}/quiz', [A\QuizController::class, 'edit'])->name('quizzes.edit');
    Route::put('lessons/{lesson}/quiz', [A\QuizController::class, 'update'])->name('quizzes.update');
    Route::post('lessons/{lesson}/quiz/generate', [A\QuizController::class, 'generate'])->middleware('throttle:ai')->name('quizzes.generate');

    // Admin-only management
    Route::middleware('admin')->group(function () {
        Route::get('users', [A\UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [A\UserController::class, 'create'])->name('users.create');
        Route::post('users', [A\UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [A\UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [A\UserController::class, 'update'])->name('users.update');

        Route::resource('categories', A\CategoryController::class)->except(['show']);
        Route::get('reviews', [A\ReviewController::class, 'index'])->name('reviews.index');
        Route::post('reviews/{review}/approve', [A\ReviewController::class, 'approve'])->name('reviews.approve');
        Route::delete('reviews/{review}', [A\ReviewController::class, 'destroy'])->name('reviews.destroy');

        Route::resource('testimonials', A\TestimonialController::class)->except(['show']);
        Route::resource('partners', A\PartnerController::class)->except(['show']);
        Route::resource('centers', A\CenterController::class)->except(['show']);

        // Site design: header/footer, themes; optimization tools
        Route::get('layout', [A\LayoutController::class, 'edit'])->name('layout.edit');
        Route::put('layout', [A\LayoutController::class, 'update'])->name('layout.update');
        Route::post('themes/{theme}', [A\LayoutController::class, 'applyTheme'])->name('themes.apply');
        Route::get('optimize', [A\OptimizeController::class, 'index'])->name('optimize.index');
        Route::put('optimize', [A\OptimizeController::class, 'update'])->name('optimize.update');
        Route::post('optimize/{action}', [A\OptimizeController::class, 'run'])->name('optimize.run');
        Route::resource('posts', A\PostController::class)->except(['show']);
        Route::resource('resources', A\ResourceController::class)->except(['show']);
        Route::resource('pages', A\PageController::class)->except(['show']);
        Route::resource('products', A\ProductController::class)->except(['show']);

        Route::get('orders', [A\OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [A\OrderController::class, 'show'])->name('orders.show');
        Route::put('orders/{order}', [A\OrderController::class, 'update'])->name('orders.update');
        Route::get('orders/{order}/receipt', [A\OrderController::class, 'receipt'])->name('orders.receipt');
        Route::resource('coupons', A\CouponController::class)->except(['show']);
        Route::get('product-reviews', [A\ProductReviewController::class, 'index'])->name('product-reviews.index');
        Route::post('product-reviews/{review}/approve', [A\ProductReviewController::class, 'approve'])->name('product-reviews.approve');
        Route::delete('product-reviews/{review}', [A\ProductReviewController::class, 'destroy'])->name('product-reviews.destroy');

        Route::get('tools', [A\ToolController::class, 'index'])->name('tools.index');
        Route::put('tools', [A\ToolController::class, 'update'])->name('tools.update');
        Route::put('tool-suggestions/{suggestion}', [A\ToolController::class, 'updateSuggestion'])->name('tool-suggestions.update');
        Route::delete('tool-suggestions/{suggestion}', [A\ToolController::class, 'destroySuggestion'])->name('tool-suggestions.destroy');

        Route::get('messages', [A\ContactMessageController::class, 'index'])->name('messages.index');
        Route::get('messages/{message}', [A\ContactMessageController::class, 'show'])->name('messages.show');
        Route::delete('messages/{message}', [A\ContactMessageController::class, 'destroy'])->name('messages.destroy');

        Route::get('certificate-requests', [A\CertificateRequestController::class, 'index'])->name('certificate-requests.index');
        Route::get('certificate-requests/{certificateRequest}', [A\CertificateRequestController::class, 'show'])->name('certificate-requests.show');
        Route::put('certificate-requests/{certificateRequest}', [A\CertificateRequestController::class, 'update'])->name('certificate-requests.update');

        Route::get('certificates', [A\IssuedCertificateController::class, 'index'])->name('certificates.index');
        Route::get('certificates/create', [A\IssuedCertificateController::class, 'create'])->name('certificates.create');
        Route::get('certificates/studio', [A\CertificateStudioController::class, 'edit'])->name('certificates.studio');
        Route::put('certificates/studio', [A\CertificateStudioController::class, 'update'])->name('certificates.studio.update');
        Route::post('certificates/studio/designs', [A\CertificateStudioController::class, 'create'])->name('certificates.studio.create');
        Route::delete('certificates/studio/designs/{design}', [A\CertificateStudioController::class, 'destroy'])->name('certificates.studio.destroy');
        Route::post('certificates/studio/designs/{design}/default', [A\CertificateStudioController::class, 'makeDefault'])->name('certificates.studio.default');
        Route::get('certificates/export', [A\IssuedCertificateController::class, 'export'])->name('certificates.export');
        Route::get('certificates/transcript-template', [A\TranscriptController::class, 'template'])->name('transcripts.template');
        Route::put('certificates/transcript-template', [A\TranscriptController::class, 'updateTemplate'])->name('transcripts.template.update');
        Route::get('certificates/pdf', [A\IssuedCertificateController::class, 'pdf'])->name('certificates.pdf');
        Route::post('certificates', [A\IssuedCertificateController::class, 'store'])->name('certificates.store');
        Route::get('certificates/{certificate}', [A\IssuedCertificateController::class, 'show'])->name('certificates.show');
        Route::put('certificates/{certificate}', [A\IssuedCertificateController::class, 'update'])->name('certificates.update');
        Route::get('certificates/{certificate}/transcript', [A\TranscriptController::class, 'forCertificate'])->name('transcripts.certificate');
        Route::post('certificates/{certificate}/regenerate-code', [A\IssuedCertificateController::class, 'regenerateCode'])->name('certificates.regenerate-code');
        Route::post('certificates/{certificate}/revoke', [A\IssuedCertificateController::class, 'revoke'])->name('certificates.revoke');
        Route::post('certificates/{certificate}/restore', [A\IssuedCertificateController::class, 'restore'])->name('certificates.restore');
        Route::get('certificates/{certificate}/qr.svg', [A\IssuedCertificateController::class, 'qr'])->name('certificates.qr');

        Route::get('transcripts', [A\TranscriptController::class, 'index'])->name('transcripts.index');
        Route::get('transcripts/create', [A\TranscriptController::class, 'create'])->name('transcripts.create');
        Route::post('transcripts', [A\TranscriptController::class, 'store'])->name('transcripts.store');
        Route::get('transcripts/export', [A\TranscriptController::class, 'export'])->name('transcripts.export');
        Route::get('transcripts/pdf', [A\TranscriptController::class, 'pdf'])->name('transcripts.pdf');
        Route::get('transcripts/{transcript}', [A\TranscriptController::class, 'edit'])->name('transcripts.edit');
        Route::put('transcripts/{transcript}', [A\TranscriptController::class, 'update'])->name('transcripts.update');
        Route::post('transcripts/{transcript}/reset', [A\TranscriptController::class, 'reset'])->name('transcripts.reset');
        Route::delete('transcripts/{transcript}', [A\TranscriptController::class, 'destroy'])->name('transcripts.destroy');

        Route::post('settings/mail/test', [A\SettingsController::class, 'testMail'])->middleware('throttle:forms')->name('settings.mail.test');
        Route::get('settings/{group?}', [A\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings/{group}', [A\SettingsController::class, 'update'])->name('settings.update');

        Route::get('audit-log', [A\AuditLogController::class, 'index'])->name('audit.index');

        Route::post('system/migrate', [A\SystemController::class, 'migrate'])->name('system.migrate');

        // Visual page builder (target = "home" or a page id)
        Route::post('builder/upload', [A\BuilderController::class, 'upload'])->middleware('throttle:uploads')->name('builder.upload');
        Route::get('builder/{target}', [A\BuilderController::class, 'edit'])->name('builder.edit');
        Route::put('builder/{target}', [A\BuilderController::class, 'save'])->name('builder.save');
        Route::post('builder/{target}/preview', [A\BuilderController::class, 'preview'])->name('builder.preview');
        Route::post('builder/{target}/disable', [A\BuilderController::class, 'disable'])->name('builder.disable');
    });
});
