<?php

use App\Http\Controllers\Admin\AccountSetupController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\ContentRevisionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FontController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\MailboxController;
use App\Http\Controllers\Admin\MailSettingsController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MenuController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PlatformController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PrivacyController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SelfTestController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\SiteEditorController;
use App\Http\Controllers\Admin\SocialLinkController;
use App\Http\Controllers\Admin\TestimonialController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\ThemePresetController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ProjectDetailController;
use App\Http\Controllers\PublicBlogController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicPortfolioController;
use App\Http\Controllers\PublicTestimonialController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicPortfolioController::class, 'index'])->middleware('record.pageview')->name('portfolio.home');
Route::get('/projects/{slug}', [ProjectDetailController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->middleware('record.pageview')->name('portfolio.projects.show');
Route::get('/blog', [PublicBlogController::class, 'index'])->middleware('record.pageview')->name('portfolio.blog.index');
Route::get('/blog/feed.xml', [PublicBlogController::class, 'feed'])->name('portfolio.blog.feed');
Route::get('/blog/{postSlug}', [PublicBlogController::class, 'show'])->where('postSlug', '[a-z0-9]+(?:-[a-z0-9]+)*')->middleware('record.pageview')->name('portfolio.blog.show');
Route::get('/sitemap.xml', [ProjectDetailController::class, 'sitemap'])->name('portfolio.sitemap');
Route::get('/robots.txt', [ProjectDetailController::class, 'robots'])->name('portfolio.robots');
Route::get('/.well-known/security.txt', [ProjectDetailController::class, 'securityTxt'])->name('portfolio.security-txt');
Route::get('/privacy', [PublicPageController::class, 'privacy'])->middleware('record.pageview')->name('portfolio.privacy');
Route::get('/fonts/{fontAsset}', [FontController::class, 'show'])->name('fonts.show');
Route::get('/media/{mediaAsset}', [MediaController::class, 'show'])->name('media.show');
Route::post('/contact', [PublicContactController::class, 'store'])
    ->middleware(['throttle:3,10', 'throttle:contact-global'])
    ->name('contact.store');
Route::get('/testimonials/new', [PublicTestimonialController::class, 'create'])->name('testimonials.create');
Route::post('/testimonials', [PublicTestimonialController::class, 'store'])
    ->middleware(['throttle:3,10', 'throttle:testimonial-global'])
    ->name('testimonials.store');
Route::get('/preview', [PublicPortfolioController::class, 'preview'])
    ->middleware(['auth', 'auth.session', 'admin', 'admin.idle', 'admin.permission'])
    ->name('portfolio.preview');
Route::get('/{asset}', [PublicPortfolioController::class, 'asset'])
    ->where('asset', 'styles\\.css|app\\.mjs|portfolio-data\\.mjs|favicon\\.svg');

Route::middleware('guest')->group(function () {
    Route::get('/admin/login', [AuthController::class, 'create'])->name('login');
    Route::post('/admin/login', [AuthController::class, 'store'])->middleware('throttle:5,1')->name('admin.login');
    Route::get('/admin/login/two-factor', [AuthController::class, 'challenge'])->name('admin.two-factor');
    Route::get('/admin/setup/{token}', [AccountSetupController::class, 'show'])->name('admin.setup');
    Route::post('/admin/setup/{token}', [AccountSetupController::class, 'store'])->middleware('throttle:10,1')->name('admin.setup.store');
    Route::post('/admin/login/two-factor', [AuthController::class, 'verifyChallenge'])->middleware('throttle:10,1')->name('admin.two-factor.verify');
});

Route::middleware(['auth', 'auth.session', 'admin', 'admin.idle', 'admin.permission'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
    Route::post('/analytics/google/connect', [AnalyticsController::class, 'connect'])->middleware('throttle:5,1')->name('analytics.google.connect');
    Route::get('/analytics/google/callback', [AnalyticsController::class, 'callback'])->name('analytics.google.callback');
    Route::delete('/analytics/google', [AnalyticsController::class, 'disconnect'])->name('analytics.google.disconnect');
    Route::get('/updates', [PlatformController::class, 'updates'])->name('platform.updates');
    Route::get('/github-projects', [PlatformController::class, 'github'])->name('platform.github');
    Route::get('/seo-monitor', [PlatformController::class, 'seo'])->name('platform.seo');
    Route::get('/seo', [SeoController::class, 'index'])->name('seo.index');
    Route::post('/seo/refresh', [SeoController::class, 'refresh'])->middleware('throttle:10,1')->name('seo.refresh');
    Route::get('/seo/page', [SeoController::class, 'edit'])->name('seo.edit');
    Route::put('/seo/page', [SeoController::class, 'update'])->name('seo.update');
    Route::put('/seo/bulk', [SeoController::class, 'bulk'])->name('seo.bulk');
    Route::get('/seo/images', [SeoController::class, 'images'])->name('seo.images');
    Route::put('/seo/images', [SeoController::class, 'updateImages'])->name('seo.images.update');
    Route::get('/seo/redirects', [SeoController::class, 'redirects'])->name('seo.redirects');
    Route::post('/seo/redirects', [SeoController::class, 'storeRedirect'])->name('seo.redirects.store');
    Route::delete('/seo/redirects/{seoRedirect}', [SeoController::class, 'destroyRedirect'])->name('seo.redirects.destroy');
    Route::get('/seo/indexing', [SeoController::class, 'indexing'])->name('seo.indexing');
    Route::get('/seo/export', [SeoController::class, 'export'])->middleware('throttle:10,1')->name('seo.export');
    Route::get('/notifications', [PlatformController::class, 'notifications'])->name('platform.notifications');
    Route::get('/help', [HelpController::class, 'index'])->name('help.index');
    Route::get('/help/{topic}', [HelpController::class, 'show'])->where('topic', '[a-z]+(?:-[a-z]+)*')->name('help.show');
    Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:admin-search')->name('search');
    Route::get('/health', [HealthController::class, 'index'])->name('health');
    Route::get('/self-test', [SelfTestController::class, 'index'])->name('self-test');
    Route::post('/self-test/run', [SelfTestController::class, 'run'])->middleware('throttle:5,10')->name('self-test.run');
    Route::post('/health/check', [HealthController::class, 'check'])->middleware('throttle:5,1')->name('health.check');
    Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
    Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:5,1')->name('backups.store');
    Route::post('/backups/{name}/verify', [BackupController::class, 'verify'])->middleware('throttle:10,1')->name('backups.verify');
    Route::post('/backups/{name}/download', [BackupController::class, 'download'])->middleware('throttle:5,1')->name('backups.download');
    Route::delete('/backups/{name}', [BackupController::class, 'destroy'])->middleware('throttle:5,1')->name('backups.destroy');
    Route::get('/privacy', [PrivacyController::class, 'index'])->name('privacy');
    Route::post('/privacy/lookup', [PrivacyController::class, 'lookup'])->middleware('throttle:30,1')->name('privacy.lookup');
    Route::put('/privacy/retention', [PrivacyController::class, 'retention'])->name('privacy.retention');
    Route::post('/privacy/export', [PrivacyController::class, 'export'])->middleware('throttle:10,1')->name('privacy.export');
    Route::delete('/privacy/erase', [PrivacyController::class, 'erase'])->middleware('throttle:5,1')->name('privacy.erase');
    Route::get('/security', [SecurityController::class, 'index'])->name('security');
    Route::delete('/security/sessions', [SecurityController::class, 'logoutOtherSessions'])->middleware('throttle:5,1')->name('security.sessions.destroy');
    Route::post('/security/two-factor', [SecurityController::class, 'startTwoFactor'])->middleware('throttle:5,1')->name('security.two-factor.start');
    Route::post('/security/two-factor/confirm', [SecurityController::class, 'confirmTwoFactor'])->middleware('throttle:5,1')->name('security.two-factor.confirm');
    Route::post('/security/two-factor/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes'])->middleware('throttle:5,1')->name('security.two-factor.recovery');
    Route::delete('/security/two-factor', [SecurityController::class, 'disableTwoFactor'])->middleware('throttle:5,1')->name('security.two-factor.disable');
    Route::put('/notification-preferences', [PlatformController::class, 'preferences'])->name('platform.preferences');
    Route::post('/notifications/read-all', [PlatformController::class, 'readAll'])->name('platform.notices.read-all');
    Route::post('/platform/check/{kind}', [PlatformController::class, 'scan'])->middleware('throttle:6,1')->name('platform.scan');
    Route::post('/updates/{releaseCandidate}/verify', [PlatformController::class, 'prepare'])->middleware('throttle:3,1')->name('platform.prepare');
    Route::post('/updates/{releaseCandidate}/approve', [PlatformController::class, 'approve'])->middleware('throttle:3,1')->name('platform.approve');
    Route::post('/updates/{releaseCandidate}/deploy', [PlatformController::class, 'deploy'])->middleware('throttle:3,1')->name('platform.deploy');
    Route::post('/updates/{releaseCandidate}/deployment-status', [PlatformController::class, 'deploymentStatus'])->middleware('throttle:6,1')->name('platform.deployment-status');
    Route::post('/github-projects/{githubRepository}/review', [PlatformController::class, 'review'])->name('platform.review');
    Route::patch('/notifications/{platformNotice}', [PlatformController::class, 'notice'])->name('platform.notice');
    Route::get('/site-editor', [SiteEditorController::class, 'edit'])->name('site-editor.edit');
    Route::put('/site-editor', [SiteEditorController::class, 'update'])->name('site-editor.update');
    Route::get('/themes', [ThemeController::class, 'index'])->name('themes.index');
    Route::post('/themes', [ThemePresetController::class, 'store'])->name('themes.store');
    Route::post('/themes/save', [ThemeController::class, 'store'])->name('themes.save');
    Route::post('/themes/apply', [ThemeController::class, 'apply'])->middleware('throttle:10,1')->name('themes.apply');
    Route::post('/themes/export', [ThemeController::class, 'export'])->name('themes.export');
    Route::post('/themes/import', [ThemeController::class, 'import'])->middleware('throttle:10,1')->name('themes.import');
    Route::put('/themes/{themePreset}', [ThemeController::class, 'update'])->name('themes.update');
    Route::delete('/themes/{themePreset}', [ThemePresetController::class, 'destroy'])->name('themes.destroy');
    Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
    Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
    Route::put('/sections/{portfolioSection}', [SectionController::class, 'update'])->name('sections.update');
    Route::delete('/sections/{portfolioSection}', [SectionController::class, 'destroy'])->name('sections.destroy');
    Route::get('/revisions', [ContentRevisionController::class, 'index'])->name('revisions.index');
    Route::post('/revisions/{contentRevision}/restore', [ContentRevisionController::class, 'restore'])->name('revisions.restore');
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::post('/media', [MediaController::class, 'store'])->name('media.store');
    Route::get('/media/{mediaAsset}/download', [MediaController::class, 'download'])->name('media.download');
    Route::put('/media/{mediaAsset}', [MediaController::class, 'update'])->name('media.update');
    Route::delete('/media/{mediaAsset}', [MediaController::class, 'destroy'])->name('media.destroy');
    Route::get('/fonts', [FontController::class, 'index'])->name('fonts.index');
    Route::post('/fonts', [FontController::class, 'store'])->name('fonts.store');
    Route::post('/fonts/google', [FontController::class, 'importGoogle'])->middleware('throttle:10,1')->name('fonts.google');
    Route::put('/fonts/{fontAsset}', [FontController::class, 'update'])->name('fonts.update');
    Route::delete('/fonts/{fontAsset}', [FontController::class, 'destroy'])->name('fonts.destroy');
    Route::get('/testimonials', [TestimonialController::class, 'index'])->name('testimonials.index');
    Route::post('/testimonials', [TestimonialController::class, 'store'])->name('testimonials.store');
    Route::put('/testimonials/{testimonial}', [TestimonialController::class, 'update'])->name('testimonials.update');
    Route::patch('/testimonials/{testimonial}/status', [TestimonialController::class, 'moderate'])->name('testimonials.moderate');
    Route::delete('/testimonials/{testimonial}', [TestimonialController::class, 'destroy'])->name('testimonials.destroy');
    Route::post('/testimonials/submissions', [TestimonialController::class, 'submissions'])->name('testimonials.submissions');
    Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
    Route::post('/menus/customise', [MenuController::class, 'customise'])->name('menus.customise');
    Route::post('/menus/automatic', [MenuController::class, 'automatic'])->name('menus.automatic');
    Route::post('/menus/items', [MenuController::class, 'store'])->name('menus.store');
    Route::put('/menus/items/{menuItem}', [MenuController::class, 'update'])->name('menus.update');
    Route::patch('/menus/items/{menuItem}/move', [MenuController::class, 'move'])->name('menus.move');
    Route::delete('/menus/items/{menuItem}', [MenuController::class, 'destroy'])->name('menus.destroy');
    Route::get('/social', [SocialLinkController::class, 'index'])->name('social.index');
    Route::post('/social', [SocialLinkController::class, 'store'])->name('social.store');
    Route::put('/social/{socialLink}', [SocialLinkController::class, 'update'])->name('social.update');
    Route::patch('/social/{socialLink}/move', [SocialLinkController::class, 'move'])->name('social.move');
    Route::delete('/social/{socialLink}', [SocialLinkController::class, 'destroy'])->name('social.destroy');
    Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
    Route::get('/pages/create', [PageController::class, 'create'])->name('pages.create');
    Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
    Route::get('/pages/{page}/edit', [PageController::class, 'edit'])->name('pages.edit');
    Route::get('/pages/{page}/preview', [PageController::class, 'preview'])->name('pages.preview');
    Route::put('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::post('/pages/{page}/duplicate', [PageController::class, 'duplicate'])->name('pages.duplicate');
    Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
    Route::post('/pages/{page}/restore', [PageController::class, 'restore'])->whereNumber('page')->name('pages.restore');
    Route::delete('/pages/{page}/permanently', [PageController::class, 'forceDestroy'])->whereNumber('page')->name('pages.force-destroy');
    Route::get('/blog', [PostController::class, 'index'])->name('posts.index');
    Route::get('/blog/create', [PostController::class, 'create'])->name('posts.create');
    Route::post('/blog', [PostController::class, 'store'])->name('posts.store');
    Route::get('/blog/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::get('/blog/{post}/preview', [PostController::class, 'preview'])->name('posts.preview');
    Route::put('/blog/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::post('/blog/{post}/duplicate', [PostController::class, 'duplicate'])->name('posts.duplicate');
    Route::delete('/blog/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('/blog/{post}/restore', [PostController::class, 'restore'])->whereNumber('post')->name('posts.restore');
    Route::delete('/blog/{post}/permanently', [PostController::class, 'forceDestroy'])->whereNumber('post')->name('posts.force-destroy');
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->middleware('throttle:10,1')->name('users.store');
    Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->middleware('throttle:10,1')->name('users.role');
    Route::post('/users/{user}/link', [UserController::class, 'link'])->middleware('throttle:10,1')->name('users.link');
    Route::delete('/users/{user}', [UserController::class, 'revoke'])->middleware('throttle:10,1')->name('users.revoke');
    Route::get('/inbox', [ContactMessageController::class, 'index'])->name('inbox.index');
    Route::patch('/inbox/{contactMessage}', [ContactMessageController::class, 'update'])->name('inbox.update');
    Route::delete('/inbox/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('inbox.destroy');
    // Email settings: the account the site sends mail through and the Mailbox reads. Owner-only
    // (not in Roles::ROUTES), because whoever controls it can read every email the site sends.
    Route::get('/email-settings', [MailSettingsController::class, 'show'])->name('mail-settings.show');
    Route::put('/email-settings', [MailSettingsController::class, 'update'])->middleware('throttle:10,1')->name('mail-settings.update');
    Route::post('/email-settings/test-send', [MailSettingsController::class, 'testSend'])->middleware('throttle:5,1')->name('mail-settings.test-send');
    Route::post('/email-settings/test-mailbox', [MailSettingsController::class, 'testMailbox'])->middleware('throttle:5,1')->name('mail-settings.test-mailbox');
    // The owner's own email (IMAP/SMTP). Folder and UID travel as parameters
    // because IMAP folder names contain dots and slashes.
    Route::get('/mailbox', [MailboxController::class, 'index'])->middleware('throttle:mailbox-read')->name('mailbox.index');
    Route::get('/mailbox/poll', [MailboxController::class, 'poll'])->middleware('throttle:mailbox-poll')->name('mailbox.poll');
    Route::get('/mailbox/message', [MailboxController::class, 'show'])->middleware('throttle:mailbox-read')->name('mailbox.show');
    Route::get('/mailbox/message/body', [MailboxController::class, 'body'])->middleware('throttle:mailbox-read')->name('mailbox.body');
    Route::get('/mailbox/message/attachment', [MailboxController::class, 'attachment'])->middleware('throttle:mailbox-read')->name('mailbox.attachment');
    Route::get('/mailbox/compose', [MailboxController::class, 'compose'])->middleware('throttle:mailbox-read')->name('mailbox.compose');
    Route::post('/mailbox/send', [MailboxController::class, 'send'])->middleware('throttle:mailbox-send')->name('mailbox.send');
    Route::patch('/mailbox/message/seen', [MailboxController::class, 'seen'])->middleware('throttle:mailbox-change')->name('mailbox.seen');
    Route::post('/mailbox/message/move', [MailboxController::class, 'move'])->middleware('throttle:mailbox-change')->name('mailbox.move');
    Route::delete('/mailbox/message', [MailboxController::class, 'destroy'])->middleware('throttle:mailbox-change')->name('mailbox.destroy');
});

// Standalone pages live at the top level. Registered last, and the pattern
// excludes every reserved address, so a page can never hide an existing route.
Route::get('/{pageSlug}', [PublicPageController::class, 'show'])
    ->where('pageSlug', '(?!(?:admin|api|app|blog|contact|favicon|fonts|home|index|login|logout|media|pages|preview|privacy|projects|robots|sitemap|storage|styles|testimonials|up|portfolio-data|build|vendor|assets|public)$)[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('record.pageview')
    ->name('portfolio.pages.show');
