<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\LearningCatalogController;
use App\Http\Controllers\Admin\OrganizationMailboxController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\CourseDocumentController;
use App\Http\Controllers\CourseMaterialController;
use App\Http\Controllers\LearningController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LearningController::class, 'index'])->name('home');
Route::get('modules', [LearningController::class, 'modules'])->name('modules.index');
Route::get('modules/{module:slug}', [LearningController::class, 'showModule'])->name('modules.show');
Route::get('courses', [LearningController::class, 'courses'])->name('courses.index');
Route::get('courses/{course:slug}', [LearningController::class, 'showCourse'])->name('courses.show');
Route::get('courses/{course:slug}/lessons/{lesson:slug}', [LearningController::class, 'showLesson'])->name('lessons.show');
Route::get('courses/{course:slug}/documents/{document}', [CourseDocumentController::class, 'show'])->name('documents.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [LearningController::class, 'index'])->name('dashboard');
    Route::get('progress', [LearningController::class, 'progress'])->name('learning.progress');
    Route::get('my-materials', [LearningController::class, 'materials'])->name('learning.materials');
    Route::post('lessons/{lesson}/complete', [LearningController::class, 'completeLesson'])->name('lessons.complete');
    Route::post('lessons/{lesson}/timer', [LearningController::class, 'updateLessonTimer'])->name('lessons.timer');
    Route::get('materials/{material}/download', [CourseMaterialController::class, 'download'])->name('materials.download');
    Route::get('courses/{course:slug}/documents/{document}/files/{index}', [CourseDocumentController::class, 'download'])->name('documents.files.download');
    Route::get('announcements', [CommunicationController::class, 'announcements'])->name('announcements.index');
    Route::get('messages', [CommunicationController::class, 'inbox'])->name('messages.index');
    Route::get('messages/{participant}', [CommunicationController::class, 'showConversation'])->name('messages.show');
    Route::post('messages/{participant}', [CommunicationController::class, 'storeMessage'])->name('messages.store');
    Route::get('courses/{course:slug}/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
    Route::get('assessments/{assessment:slug}', [AssessmentController::class, 'show'])->name('assessments.show');
    Route::post('assessments/{assessment:slug}/attempts', [AssessmentController::class, 'submit'])->name('assessments.attempts.store');
    Route::get('assessments/{assessment:slug}/attempts/{attempt}', [AssessmentController::class, 'showAttempt'])->name('assessments.attempts.show');
    Route::get('assessments/{assessment:slug}/certificate', [AssessmentController::class, 'certificate'])->name('assessments.certificate');

    Route::middleware('role:admin')->group(function () {
        Route::post('admin/announcements', [CommunicationController::class, 'storeAnnouncement'])->name('announcements.store');
        Route::patch('lessons/{lesson}/prerequisite', [LearningController::class, 'updatePrerequisite'])->name('lessons.prerequisite');
        Route::post('courses/{course:slug}/lessons', [LearningCatalogController::class, 'storeLesson'])->name('lessons.store');
        Route::delete('courses/{course:slug}/lessons/{lesson}', [LearningCatalogController::class, 'destroyLesson'])->name('lessons.destroy');
        Route::post('courses/{course:slug}/documents', [CourseDocumentController::class, 'store'])->name('documents.store');
        Route::patch('courses/{course}/banner', [LearningCatalogController::class, 'updateCourseBanner'])->name('courses.banner.update');
        Route::post('courses/{course}/sections', [LearningCatalogController::class, 'storeSection'])->name('courses.sections.store');
        Route::patch('courses/{course}/sections/order', [LearningCatalogController::class, 'reorderSections'])->name('courses.sections.reorder');
        Route::patch('courses/{course}/sections/{section}', [LearningCatalogController::class, 'updateSection'])->name('courses.sections.update');
        Route::post('courses/{course:slug}/materials', [CourseMaterialController::class, 'store'])->name('materials.store');
        Route::delete('materials/{material}', [CourseMaterialController::class, 'destroy'])->name('materials.destroy');
        Route::get('courses/{course:slug}/assessments/create', [AssessmentController::class, 'create'])->name('assessments.create');
        Route::post('courses/{course:slug}/assessments', [AssessmentController::class, 'store'])->name('assessments.store');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('admin/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('admin/catalog', [LearningCatalogController::class, 'index'])->name('admin.catalog');
        Route::post('admin/courses', [LearningCatalogController::class, 'storeCourse'])->name('admin.courses.store');
        Route::patch('courses/{course}/details', [LearningCatalogController::class, 'updateCourseDetails'])->name('courses.details.update');
        Route::patch('admin/courses/{course}/settings', [LearningCatalogController::class, 'updateSettings'])->name('admin.courses.settings');
        Route::get('admin/enrollments', [EnrollmentController::class, 'index'])->name('admin.enrollments');
        Route::post('admin/enrollments', [EnrollmentController::class, 'store'])->name('admin.enrollments.store');
        Route::delete('admin/enrollments/{enrollment}', [EnrollmentController::class, 'destroy'])->name('admin.enrollments.destroy');
        Route::get('admin/users', [UserRoleController::class, 'index'])->name('admin.users');
        Route::get('admin/users/mail/connect', [OrganizationMailboxController::class, 'connect'])->name('admin.mail.connect');
        Route::get('admin/users/mail/callback', [OrganizationMailboxController::class, 'callback'])->name('admin.mail.callback');
        Route::post('admin/users/mail/test', [OrganizationMailboxController::class, 'sendTest'])->name('admin.mail.test');
        Route::post('admin/users', [UserRoleController::class, 'store'])->name('admin.users.store');
        Route::post('admin/users/import', [UserRoleController::class, 'importStudents'])->name('admin.users.import');
        Route::put('admin/users/{user}', [UserRoleController::class, 'save'])->name('admin.users.save');
        Route::post('admin/users/{user}/reset-password', [UserRoleController::class, 'resetPassword'])->name('admin.users.reset-password');
        Route::delete('admin/users/{user}', [UserRoleController::class, 'destroy'])->name('admin.users.destroy');
        Route::patch('admin/users/{user}/role', [UserRoleController::class, 'update'])->name('admin.users.role');
    });
});

require __DIR__.'/settings.php';
