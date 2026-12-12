<?php

use App\Http\Controllers\Api\Admin\AdminAuditController;
use App\Http\Controllers\Api\Admin\AdminCourseController;
use App\Http\Controllers\Api\Admin\AdminCourseOfferingController;
use App\Http\Controllers\Api\Admin\AdminEntityController;
use App\Http\Controllers\Api\Admin\AdminInstructorController;
use App\Http\Controllers\Api\Admin\AdminRoleController;
use App\Http\Controllers\Api\Admin\AdminApiKeyController;
use App\Http\Controllers\Api\Admin\AdminIntegrationController;
use App\Http\Controllers\Api\Admin\AdminScheduleSettingCurrentController;
use App\Http\Controllers\Api\Admin\AdminSchedulingConstraintController;
use App\Http\Controllers\Api\Admin\AdminTimeSlotController;
use App\Http\Controllers\Api\Admin\AdminSectionInstructorController;
use App\Http\Controllers\Api\Admin\AdminSemesterController;
use App\Http\Controllers\Api\Admin\AdminSpecializationController;
use App\Http\Controllers\Api\Admin\AdminStudentController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Coordinator\CoordinatorCourseSemesterController;
use App\Http\Controllers\Api\Coordinator\CoordinatorLectureRequestController;
use App\Http\Controllers\Api\Coordinator\CoordinatorScheduleBoardContextController;
use App\Http\Controllers\Api\Coordinator\CoordinatorScheduleController;
use App\Http\Controllers\Api\Exams\ExamGradeController;
use App\Http\Controllers\Api\Exams\ExamSessionController;
use App\Http\Controllers\Api\Identity\ImpersonationController;
use App\Http\Controllers\Api\Identity\PreferenceController;
use App\Http\Controllers\Api\Identity\SessionController;
use App\Http\Controllers\Api\Identity\TwoFactorController;
use App\Http\Controllers\Api\Identity\UserRoleController;
use App\Http\Controllers\Api\Identity\UserSecurityController;
use App\Http\Controllers\Api\Instructor\InstructorAvailabilityController;
use App\Http\Controllers\Api\Instructor\InstructorAvailabilityGridContextController;
use App\Http\Controllers\Api\Instructor\InstructorLectureRequestController;
use App\Http\Controllers\Api\Instructor\InstructorPdfController;
use App\Http\Controllers\Api\Instructor\InstructorScheduleController;
use App\Http\Controllers\Api\Management\ManagementReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationDeviceController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Student\StudentGradeController;
use App\Http\Controllers\Api\Student\StudentPdfController;
use App\Http\Controllers\Api\Student\StudentScheduleController;
use App\Http\Controllers\Api\System\BackupController;
use App\Http\Controllers\Api\System\ExportController;
use App\Http\Controllers\Api\System\FileController;
use App\Http\Controllers\Api\System\HealthController;
use App\Http\Controllers\Api\System\ImportController;
use App\Http\Controllers\Api\System\LookupController;
use App\Http\Controllers\Api\System\MaintenanceController;
use App\Http\Controllers\Api\System\QueueController;
use App\Http\Controllers\Api\System\SearchController;
use App\Http\Controllers\Api\System\SettingController;
use App\Http\Controllers\Api\UserSettingController;
use App\Http\Controllers\ScheduleGenerationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Open to anyone: whether the system is up, the settings the sign-in page
// shows (institution name, password rule, maintenance), and file links whose
// signature is their permission.
Route::get('/health', [HealthController::class, 'live'])->name('health.live');
Route::get('/ready', [HealthController::class, 'ready'])->name('health.ready');
Route::get('/system/status', [LookupController::class, 'status'])->name('system.status');
Route::middleware('signed')->get('/files/{id}/download', [FileController::class, 'download'])->name('files.download');

// Signing in and getting back in. Answers carry an error code and a message
// in the request's language (Accept-Language).
Route::middleware('throttle:login')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');
    Route::post('/auth/2fa/challenge', [TwoFactorController::class, 'challenge'])->name('auth.two_factor.challenge');
});
Route::middleware('throttle:password-reset')->group(function () {
    Route::post('/auth/register/request-otp', [AuthController::class, 'requestRegisterOtp']);
    Route::post('/auth/forgot-password/request-otp', [AuthController::class, 'requestForgotPasswordOtp']);
    // The plan's name for the same step.
    Route::post('/auth/forgot-password', [AuthController::class, 'requestForgotPasswordOtp']);
});
Route::post('/auth/register/verify-otp', [AuthController::class, 'verifyRegisterOtp']);
Route::post('/auth/forgot-password/reset', [AuthController::class, 'resetPasswordWithOtp']);
Route::post('/auth/reset-password', [AuthController::class, 'resetPasswordWithOtp']);

// Everything past sign-in. An account that is switched off is refused here;
// one that must change its password or set up two-factor sign-in reaches only
// the steps that lift that hold.
/*
 * Systems outside this one, calling in with a key rather than an account.
 *
 * Not inside the signed-in group: a key is not an account, and a door reader
 * has no session. The scope named on the route is what the key must carry.
 */
Route::middleware('api_key:lookups.read')->get('/integration/ping', function (Request $request) {
    $key = $request->attributes->get('api_key');

    return response()->json([
        'ok' => true,
        'key' => $key?->name,
        'scopes' => $key?->scopes ?? [],
        'now' => now()->toIso8601String(),
    ]);
})->name('integration.ping');

Route::middleware(['auth:sanctum', 'account.active', 'security.requirements'])->group(function () {
    Route::middleware(['schedule.access'])->post('/schedule/generate', [ScheduleGenerationController::class, 'generate']);
    Route::middleware(['schedule.access'])->get('/schedule/generate/{id}', [ScheduleGenerationController::class, 'show']);

    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout_all');
    Route::middleware('permission:profile.update')->post('/auth/change-password', [AuthController::class, 'changePassword'])->name('auth.change_password');

    // The devices this account is signed in on.
    Route::get('/auth/sessions', [SessionController::class, 'index'])->name('auth.sessions');
    Route::delete('/auth/sessions/{id}', [SessionController::class, 'destroy'])->name('auth.sessions.destroy');

    // Two-factor sign-in, and confirming who you are before a sensitive action.
    Route::get('/auth/2fa', [TwoFactorController::class, 'status'])->name('auth.two_factor.status');
    Route::post('/auth/2fa/setup', [TwoFactorController::class, 'setup'])->name('auth.two_factor.setup');
    Route::post('/auth/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('auth.two_factor.confirm');
    Route::middleware('step_up')->delete('/auth/2fa', [TwoFactorController::class, 'disable'])->name('auth.two_factor.disable');
    Route::middleware('step_up')->post('/auth/2fa/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('auth.two_factor.recovery');
    Route::middleware('throttle:login')->post('/auth/step-up', [TwoFactorController::class, 'stepUp'])->name('auth.step_up');

    // Signing in as somebody else, and back.
    Route::post('/auth/impersonate/stop', [ImpersonationController::class, 'stop'])->name('auth.impersonate.stop');
    Route::middleware(['permission:users.impersonate', 'step_up'])->post('/auth/impersonate/{userId}', [ImpersonationController::class, 'start'])->name('auth.impersonate');

    // Language and theme, kept on the account.
    Route::get('/me/preferences', [PreferenceController::class, 'show'])->name('me.preferences');
    Route::put('/me/preferences', [PreferenceController::class, 'update'])->name('me.preferences.update');

    Route::middleware('permission:profile.view')->get('/profile', [ProfileController::class, 'show']);
    Route::middleware('permission:profile.update')->put('/profile', [ProfileController::class, 'update']);

    Route::middleware('permission:profile.view')->get('/profile/settings', [UserSettingController::class, 'show']);
    Route::middleware('permission:notifications.update')->put('/profile/settings', [UserSettingController::class, 'update']);

    Route::middleware('permission:notifications.view')->get('/notifications', [NotificationController::class, 'index']);
    Route::middleware('permission:notifications.update')->post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::middleware('permission:notifications.update')->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::middleware('permission:notifications.update')->delete('/notifications/{id}', [NotificationController::class, 'destroy']);
    Route::middleware('permission:notifications.update')->post('/notifications/devices', [NotificationDeviceController::class, 'store']);
    Route::middleware('permission:notifications.update')->delete('/notifications/devices', [NotificationDeviceController::class, 'destroy']);

// Reference data every screen may need, with an ETag.
    Route::get('/lookups', [LookupController::class, 'index'])->name('lookups');

    // One search across everything this person may see; each group inside is
    // gated by the permission that opens the screen it leads to.
    Route::get('/search', [SearchController::class, 'index'])->name('search');

    // Files: upload, see your own, and fetch through a signed link.
    Route::post('/files', [FileController::class, 'store'])->name('files.store');
    Route::get('/files/{id}', [FileController::class, 'show'])->name('files.show');
    Route::delete('/files/{id}', [FileController::class, 'destroy'])->name('files.destroy');

    // The import centre. Each kind of import also checks the permission that
    // creates its records by hand.
    Route::middleware('permission:imports.manage')->prefix('imports')->group(function () {
        Route::get('/types', [ImportController::class, 'types']);
        Route::get('/templates/{type}', [ImportController::class, 'template']);
        Route::get('/', [ImportController::class, 'index']);
        Route::post('/', [ImportController::class, 'store']);
        Route::get('/{id}', [ImportController::class, 'show']);
        Route::post('/{id}/mapping', [ImportController::class, 'mapping']);
        Route::post('/{id}/commit', [ImportController::class, 'commit']);
        Route::post('/{id}/cancel', [ImportController::class, 'cancel']);
        Route::get('/{id}/errors', [ImportController::class, 'errors']);
    });

    // The export centre: anyone may export a list they can already see.
    Route::prefix('exports')->group(function () {
        Route::get('/types', [ExportController::class, 'types']);
        Route::get('/', [ExportController::class, 'index']);
        Route::post('/', [ExportController::class, 'store']);
        Route::get('/{id}/download', [ExportController::class, 'download']);
        Route::delete('/{id}', [ExportController::class, 'destroy']);
    });

    Route::prefix('admin')->group(function () {
        // System: settings, maintenance, health, background work, backups.
        Route::middleware('permission:settings.view')->get('/settings', [SettingController::class, 'index']);
        Route::middleware('permission:settings.view')->get('/settings/{group}', [SettingController::class, 'show']);
        Route::middleware('permission:settings.manage')->put('/settings/{group}', [SettingController::class, 'update']);
        Route::middleware('permission:settings.manage')->post('/settings/{group}/reset', [SettingController::class, 'reset']);
        Route::middleware('permission:settings.view')->get('/maintenance', [MaintenanceController::class, 'show']);
        Route::middleware(['permission:settings.manage', 'step_up'])->post('/maintenance', [MaintenanceController::class, 'update']);
        Route::middleware('permission:system.health')->get('/health', [HealthController::class, 'index']);
        Route::middleware('permission:system.health')->post('/health/run', [HealthController::class, 'run']);
        Route::middleware('permission:system.health')->get('/queues', [QueueController::class, 'index']);
        Route::middleware('permission:system.health')->post('/queues/retry', [QueueController::class, 'retry']);
        Route::middleware('permission:system.health')->post('/queues/forget', [QueueController::class, 'forget']);
        Route::middleware('permission:system_backups.view')->get('/backups', [BackupController::class, 'index']);
        Route::middleware('permission:system_backups.create')->post('/backups', [BackupController::class, 'store']);
        // A backup holds every account and every record: fetching it asks who you are.
        Route::middleware(['permission:system_backups.view', 'step_up'])->get('/backups/{id}/download', [BackupController::class, 'download']);
        Route::middleware(['permission:system_backups.delete', 'step_up'])->delete('/backups/{id}', [BackupController::class, 'destroy']);
        Route::middleware(['permission:system_backups.restore', 'step_up'])->post('/backups/{id}/restore', [BackupController::class, 'restore']);

        Route::middleware('permission:users.view')->get('/users', [AdminUserController::class, 'index']);
        Route::middleware('permission:users.create')->post('/users', [AdminUserController::class, 'store']);
        Route::middleware('permission:users.view')->get('/users/{id}', [AdminUserController::class, 'show']);
        Route::middleware('permission:users.update')->put('/users/{id}', [AdminUserController::class, 'update']);
        Route::middleware('permission:users.delete')->delete('/users/{id}', [AdminUserController::class, 'destroy']);

        // One account's roles and reach, and its security.
        Route::middleware('permission:users.view')->get('/users/{id}/roles', [UserRoleController::class, 'index']);
        Route::middleware(['permission:roles.update', 'step_up'])->put('/users/{id}/roles', [UserRoleController::class, 'update']);
        Route::middleware('permission:users.update')->post('/users/{id}/unlock', [UserSecurityController::class, 'unlock']);
        Route::middleware(['permission:users.update', 'throttle:password-reset'])->post('/users/{id}/reset-password', [UserSecurityController::class, 'sendResetCode']);
        Route::middleware('permission:users.view')->get('/users/{id}/sessions', [UserSecurityController::class, 'sessions']);
        Route::middleware('permission:users.update')->delete('/users/{id}/sessions', [UserSecurityController::class, 'endSessions']);
        Route::middleware(['permission:users.update', 'step_up'])->delete('/users/{id}/two-factor', [UserSecurityController::class, 'resetTwoFactor']);
        Route::middleware('permission:users.view')->get('/users/{id}/login-attempts', [UserSecurityController::class, 'loginAttempts']);
        Route::middleware('permission:audit_logs.view')->get('/users/{id}/audit', [UserSecurityController::class, 'auditTrail']);

        Route::middleware('permission:instructors.view')->get('/instructors', [AdminInstructorController::class, 'index']);
        Route::middleware('permission:users.create')->post('/instructors', [AdminInstructorController::class, 'store']);
        Route::middleware('permission:instructors.view')->get('/instructors/{id}', [AdminInstructorController::class, 'show']);
        Route::middleware('permission:users.update')->put('/instructors/{id}', [AdminInstructorController::class, 'update']);
        Route::middleware('permission:users.delete')->delete('/instructors/{id}', [AdminInstructorController::class, 'destroy']);

        Route::middleware('permission:users.view')->get('/students', [AdminStudentController::class, 'index']);
        Route::middleware('permission:users.create')->post('/students', [AdminStudentController::class, 'store']);
        Route::middleware('permission:users.view')->get('/students/{id}', [AdminStudentController::class, 'show']);
        Route::middleware('permission:users.update')->put('/students/{id}', [AdminStudentController::class, 'update']);
        Route::middleware('permission:users.delete')->delete('/students/{id}', [AdminStudentController::class, 'destroy']);

        Route::middleware('permission:roles.view')->get('/roles', [AdminRoleController::class, 'index']);
        Route::middleware('permission:roles.create')->post('/roles', [AdminRoleController::class, 'store']);
        Route::middleware('permission:roles.view')->get('/roles/{id}', [AdminRoleController::class, 'show']);
        Route::middleware('permission:roles.update')->put('/roles/{id}', [AdminRoleController::class, 'update']);
        Route::middleware('permission:roles.delete')->delete('/roles/{id}', [AdminRoleController::class, 'destroy']);
        Route::middleware('permission:roles.view')->get('/permissions', [AdminRoleController::class, 'permissions']);

        Route::middleware('permission:schedule_settings.view')->get('/schedule-settings/current', [AdminScheduleSettingCurrentController::class, 'show']);
        Route::middleware('permission:schedule_settings.update')->put('/schedule-settings/current', [AdminScheduleSettingCurrentController::class, 'update']);

        // Talking to systems outside this one: the keys they call in with,
        // and the servers this one calls out to.
        Route::middleware('permission:integrations.manage')->group(function () {
            Route::get('/api-keys', [AdminApiKeyController::class, 'index']);
            Route::post('/api-keys', [AdminApiKeyController::class, 'store']);
            Route::delete('/api-keys/{id}', [AdminApiKeyController::class, 'destroy']);

            Route::get('/integrations', [AdminIntegrationController::class, 'index']);
            Route::get('/integrations/{key}', [AdminIntegrationController::class, 'show']);
            Route::put('/integrations/{key}', [AdminIntegrationController::class, 'update']);
            Route::post('/integrations/{key}/test', [AdminIntegrationController::class, 'test']);
        });

        // The shape of each teaching day: when it is open, and for what.
        Route::middleware('permission:schedule_settings.view')->get('/time-slots', [AdminTimeSlotController::class, 'index']);
        Route::middleware('permission:schedule_settings.update')->put('/time-slots', [AdminTimeSlotController::class, 'update']);

        // Rules that belong to one teacher, room, course, department or college.
        Route::middleware('permission:schedule_settings.view')->get('/scheduling-constraints', [AdminSchedulingConstraintController::class, 'index']);
        Route::middleware('permission:schedule_settings.update')->put('/scheduling-constraints', [AdminSchedulingConstraintController::class, 'update']);

        // Courses are saved whole (sections and teachers in one transaction), so
        // they have their own controller rather than the generic entity one.
        Route::middleware('permission:courses.view')->get('/courses', [AdminCourseController::class, 'index']);
        Route::middleware('permission:courses.create')->post('/courses', [AdminCourseController::class, 'store']);
        Route::middleware('permission:courses.view')->get('/courses/{id}', [AdminCourseController::class, 'show']);
        Route::middleware('permission:courses.update')->put('/courses/{id}', [AdminCourseController::class, 'update']);
        Route::middleware('permission:courses.delete')->delete('/courses/{id}', [AdminCourseController::class, 'destroy']);

        // Specializations carry the teaching staff, so deleting one is guarded
        // and can move them elsewhere: its own controller rather than the
        // generic entity one.
        Route::middleware('permission:specializations.view')->get('/specializations', [AdminSpecializationController::class, 'index']);
        Route::middleware('permission:specializations.create')->post('/specializations', [AdminSpecializationController::class, 'store']);
        Route::middleware('permission:specializations.view')->get('/specializations/{id}', [AdminSpecializationController::class, 'show']);
        Route::middleware('permission:specializations.update')->put('/specializations/{id}', [AdminSpecializationController::class, 'update']);
        Route::middleware('permission:specializations.delete')->delete('/specializations/{id}', [AdminSpecializationController::class, 'destroy']);

        // One semester at a time is the current one, and deleting a term would
        // take its offerings, timetables, lectures and marks with it: its own
        // controller rather than the generic entity one.
        Route::middleware('permission:semesters.view')->get('/semesters', [AdminSemesterController::class, 'index']);
        Route::middleware('permission:semesters.create')->post('/semesters', [AdminSemesterController::class, 'store']);
        Route::middleware('permission:semesters.view')->get('/semesters/{id}', [AdminSemesterController::class, 'show']);
        Route::middleware('permission:semesters.update')->put('/semesters/{id}', [AdminSemesterController::class, 'update']);
        Route::middleware('permission:semesters.update')->post('/semesters/{id}/current', [AdminSemesterController::class, 'makeCurrent']);
        Route::middleware('permission:semesters.delete')->delete('/semesters/{id}', [AdminSemesterController::class, 'destroy']);

        foreach (['faculties', 'departments', 'rooms', 'resources', 'sections', 'schedule-settings'] as $res) {
            Route::middleware('permission:'.str_replace('-', '_', $res).'.view')->get('/'.$res, [AdminEntityController::class, 'index'])->defaults('resource', $res);
            Route::middleware('permission:'.str_replace('-', '_', $res).'.create')->post('/'.$res, [AdminEntityController::class, 'store'])->defaults('resource', $res);
            Route::middleware('permission:'.str_replace('-', '_', $res).'.view')->get('/'.$res.'/{id}', [AdminEntityController::class, 'show'])->defaults('resource', $res);
            Route::middleware('permission:'.str_replace('-', '_', $res).'.update')->put('/'.$res.'/{id}', [AdminEntityController::class, 'update'])->defaults('resource', $res);
            Route::middleware('permission:'.str_replace('-', '_', $res).'.delete')->delete('/'.$res.'/{id}', [AdminEntityController::class, 'destroy'])->defaults('resource', $res);
        }

        Route::middleware('permission:sections.update')->post('/sections/{section}/instructors', [AdminSectionInstructorController::class, 'sync']);
        Route::middleware('permission:courses.view')->get('/course-offerings', [AdminCourseOfferingController::class, 'index']);
        Route::middleware('permission:courses.update')->post('/course-semester', [CoordinatorCourseSemesterController::class, 'sync']);

        Route::middleware('permission:audit_logs.view')->get('/audit-logs', [AdminAuditController::class, 'index']);
        Route::middleware('permission:audit_logs.view')->get('/audit-logs/new-count', [AdminAuditController::class, 'newCount']);
    });

    Route::prefix('coordinator')->group(function () {
        // The coordinator's rooms, courses and sections used to live here, on a
        // second permission family and a second controller over the very same
        // tables — unscoped, so they read exactly what /admin/* reads, but with
        // a thinner payload that had already drifted. The duplicate is gone and
        // the coordinator holds the real rooms.*, courses.* and sections.*.

        Route::middleware('permission:lecture_requests.view')->get('/lecture-requests', [CoordinatorLectureRequestController::class, 'index']);
        Route::middleware('permission:lecture_requests.update')->put('/lecture-requests/{id}', [CoordinatorLectureRequestController::class, 'update']);

        Route::middleware('permission:schedules.view')->get('/schedule-board-context', [CoordinatorScheduleBoardContextController::class, 'show']);
        Route::middleware('permission:schedules.view')->get('/schedules', [CoordinatorScheduleController::class, 'index']);
        Route::middleware('permission:schedules.create')->post('/schedules', [CoordinatorScheduleController::class, 'store']);
        Route::middleware('permission:schedules.update')->put('/schedules/{id}/sessions', [CoordinatorScheduleController::class, 'syncSessions']);
        Route::middleware('permission:schedules.view')->get('/schedules/{id}', [CoordinatorScheduleController::class, 'show']);
        Route::middleware('permission:schedules.update')->put('/schedules/{id}', [CoordinatorScheduleController::class, 'update']);
        Route::middleware('permission:schedules.delete')->delete('/schedules/{id}', [CoordinatorScheduleController::class, 'destroy']);
        Route::middleware('permission:schedules.publish')->post('/schedules/publish-from-generation', [CoordinatorScheduleController::class, 'publishFromGeneration']);
    });

    Route::prefix('instructor')->group(function () {
        Route::middleware('permission:instructor_availability.view')->get('/availability-grid-context', [InstructorAvailabilityGridContextController::class, 'show']);
        Route::middleware('permission:instructor_availability.view')->get('/availabilities', [InstructorAvailabilityController::class, 'index']);
        Route::middleware('permission:instructor_availability.create')->post('/availabilities', [InstructorAvailabilityController::class, 'store']);
        Route::middleware('permission:instructor_availability.update')->put('/availabilities/{availability}', [InstructorAvailabilityController::class, 'update']);
        Route::middleware('permission:instructor_availability.delete')->delete('/availabilities/{availability}', [InstructorAvailabilityController::class, 'destroy']);

        Route::middleware('permission:instructor.schedule.view')->get('/weekly-schedule', [InstructorScheduleController::class, 'weekly']);
        Route::middleware('permission:instructor.schedule.export')->get('/weekly-schedule/pdf', [InstructorPdfController::class, 'weeklySchedule']);

        Route::middleware('permission:instructor.requests.view')->get('/lecture-requests', [InstructorLectureRequestController::class, 'index']);
        Route::middleware('permission:instructor.requests.create')->post('/lecture-requests', [InstructorLectureRequestController::class, 'store']);
        Route::middleware('permission:instructor.requests.update')->put('/lecture-requests/{id}', [InstructorLectureRequestController::class, 'update']);
        Route::middleware('permission:instructor.requests.delete')->delete('/lecture-requests/{id}', [InstructorLectureRequestController::class, 'destroy']);
    });

    Route::prefix('student')->group(function () {
        Route::middleware('permission:student.schedule.view')->get('/weekly-schedule', [StudentScheduleController::class, 'weekly']);
        Route::middleware('permission:student.schedule.export')->get('/weekly-schedule/pdf', [StudentPdfController::class, 'weeklySchedule']);
        Route::middleware('permission:student.grades.view')->get('/grades', [StudentGradeController::class, 'bySemester']);
        Route::middleware('permission:student.grades.export')->get('/grades/pdf', [StudentPdfController::class, 'grades']);
        // Which terms this student has marks in, so the page can offer more
        // than whichever term happens to be running.
        Route::middleware('permission:student.grades.view')->get('/semesters', [StudentGradeController::class, 'semesters']);
    });

    Route::prefix('management')->group(function () {
        Route::middleware('permission:semesters.view')->get('/semesters', [ManagementReportController::class, 'semesters']);
        // The home screen reads every panel at once; the controller keeps a
        // reader who holds no report permission at all out of it.
        Route::middleware('permission:dashboard.view')->get('/reports/overview', [ManagementReportController::class, 'overview']);
        Route::middleware('permission:reports.classroom_occupancy')->get('/reports/classroom-occupancy', [ManagementReportController::class, 'classroomOccupancy']);
        Route::middleware('permission:reports.lab_utilization')->get('/reports/lab-utilization', [ManagementReportController::class, 'labUtilization']);
        Route::middleware('permission:reports.study_hours')->get('/reports/study-hours-distribution', [ManagementReportController::class, 'studyHoursDistribution']);
        Route::middleware('permission:reports.peak_periods')->get('/reports/peak-periods', [ManagementReportController::class, 'peakPeriods']);
        Route::middleware('permission:reports.resource_utilization')->get('/reports/resource-utilization', [ManagementReportController::class, 'resourceUtilization']);
        Route::middleware('permission:reports.compliance')->get('/reports/compliance-restrictions', [ManagementReportController::class, 'complianceRestrictions']);
    });

    Route::prefix('exams')->group(function () {
        Route::middleware('permission:exam_sessions.view')->get('/semesters', [ExamSessionController::class, 'semesters']);
        Route::middleware('permission:exam_sessions.view')->get('/sessions', [ExamSessionController::class, 'index']);
        // A sitting is closed on its own, and can be reopened: closing used to
        // shut every sitting of the whole section, permanently.
        Route::middleware('permission:exam_sessions.update')->post('/sessions/close', [ExamSessionController::class, 'close']);
        Route::middleware('permission:exam_sessions.update')->post('/sessions/reopen', [ExamSessionController::class, 'reopen']);
        Route::middleware('permission:exam_grades.view')->get('/grades', [ExamGradeController::class, 'index']);
        Route::middleware('permission:exam_grades.update')->post('/grades', [ExamGradeController::class, 'storeOrUpdate']);
        Route::middleware('permission:exam_grades.export')->get('/grades/session-pdf', [ExamGradeController::class, 'exportSessionPdf']);
    });
});

// The v1 shape of "who am I", kept for callers that still read it.
Route::middleware(['auth:sanctum', 'account.active'])->get('/user', function (Request $request) {
    return $request->user()->load(['role.permissions', 'instructor']);
});
