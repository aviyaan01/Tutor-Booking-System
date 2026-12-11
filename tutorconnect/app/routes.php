<?php
/**
 * Application route definitions.
 * Loaded by index.php with $router in scope.
 */

use App\Core\Router;

/** @var Router $router */

// Temporary home route rendering a simple view
$router->get('/', 'HomeController@index');

// Public static pages & contact form
$router->get('/about', 'PageController@about');
$router->get('/contact', 'PageController@showContact');
$router->post('/contact', 'PageController@submitContact');
$router->get('/terms', 'PageController@terms');
$router->get('/privacy', 'PageController@privacy');
$router->get('/faq', 'PageController@faq');
$router->get('/sitemap.xml', 'PageController@sitemap');

// Public tutor & course pages
$router->get('/tutors', 'TutorController@index');
$router->get('/tutors/{id}', 'TutorController@show');
$router->get('/courses', 'CourseController@index');
$router->get('/courses/{id}', 'CourseController@show');
$router->get('/checkout/{courseId}', 'EnrollmentController@checkout');
$router->get('/checkout/{courseId}/success', 'EnrollmentController@success');
$router->get('/subscribe/checkout/{id}', 'SubscriptionController@checkout');
$router->get('/subscribe/checkout/{id}/success', 'SubscriptionController@success');
$router->get('/certificate/{code}', 'CertificateController@show');

// Protected video lesson streaming (access control handled in VideoController)
$router->get('/video/{lessonId}', 'VideoController@stream');

// Authentication pages
$router->get('/login', 'AuthController@showLogin');
$router->post('/login', 'AuthController@login');
$router->get('/signup', 'AuthController@showSignup');
$router->post('/signup', 'AuthController@signup');
$router->get('/register', 'AuthController@showRegister');
$router->post('/register', 'AuthController@register');
$router->get('/forgot-password', 'AuthController@showForgotPassword');
$router->post('/forgot-password', 'AuthController@sendResetLink');
$router->get('/reset-password/{token}', 'AuthController@showResetPassword');
$router->post('/reset-password/{token}', 'AuthController@resetPassword');
$router->post('/logout', 'AuthController@logout');
$router->get('/auth/google', 'GoogleAuthController@start');
$router->get('/auth/google/callback', 'GoogleAuthController@callback');
$router->get('/auth/google/complete', 'GoogleAuthController@showComplete');
$router->post('/auth/google/complete', 'GoogleAuthController@submitComplete');
$router->get('/auth/google/link', 'GoogleAuthController@showLink');
$router->post('/auth/google/link', 'GoogleAuthController@submitLink');

// Student, Tutor & Admin dashboards & profile
$router->get('/profile', 'ProfileController@show');
$router->post('/profile', 'ProfileController@update');
$router->post('/profile/password', 'ProfileController@changePassword');
$router->post('/profile/avatar', 'ProfileController@uploadAvatar');
$router->get('/student/dashboard', 'StudentDashboardController@index');
$router->get('/student/subscriptions', 'SubscriptionController@studentIndex');
$router->get('/student/courses', 'LearningController@myCourses');
$router->get('/student/saved', 'FavoriteController@index');
$router->get('/learn/{courseId}', 'LearningController@player');
$router->get('/bookings', 'BookingController@studentIndex');
$router->get('/bookings/{id}/calendar.ics', 'BookingController@calendarIcs');
$router->get('/messages', 'MessageController@index');
$router->post('/messages/start', 'MessageController@start');
$router->get('/messages/{id}', 'MessageController@show');
$router->get('/tutor/dashboard', 'TutorDashboardController@index');
$router->get('/tutor/subscriptions', 'SubscriptionController@tutorIndex');
$router->get('/tutor/profile', 'TutorDashboardController@showProfile');
$router->post('/tutor/profile', 'TutorDashboardController@updateProfile');
$router->post('/tutor/type', 'TutorDashboardController@saveType');
$router->get('/tutor/verification', 'VerificationController@index');
$router->get('/verify/email/{token}', 'VerificationController@confirmEmail');
$router->get('/tutor/availability', 'TutorDashboardController@showAvailability');
$router->post('/tutor/availability', 'TutorDashboardController@createAvailability');
$router->get('/tutor/plans', 'TutorPlanController@index');
$router->post('/tutor/plans', 'TutorPlanController@save');
$router->get('/tutor/courses', 'TutorCourseController@index');
$router->get('/tutor/courses/create', 'TutorCourseController@createForm');
$router->post('/tutor/courses/create', 'TutorCourseController@store');
$router->get('/tutor/courses/{id}/edit', 'TutorCourseController@editForm');
$router->post('/tutor/courses/{id}/edit', 'TutorCourseController@update');
$router->get('/tutor/courses/{id}/lessons', 'TutorLessonController@index');
$router->get('/tutor/coupons', 'CouponController@tutorIndex');
$router->get('/admin', 'AdminController@index');
$router->get('/admin/tutors', 'AdminController@tutors');
$router->get('/admin/verification', 'AdminVerificationController@index');
$router->get('/admin/verification/file/{docId}', 'AdminVerificationController@streamFile');
$router->get('/admin/audit-log', 'AdminVerificationController@auditLog');
$router->get('/admin/courses', 'AdminCourseController@index');
$router->get('/admin/users', 'AdminController@users');
$router->get('/admin/subjects', 'AdminController@subjects');
$router->get('/admin/institutions', 'AdminDirectoryController@institutions');
$router->get('/admin/locations', 'AdminDirectoryController@locations');
$router->get('/admin/coupons', 'CouponController@adminIndex');
$router->get('/admin/messages', 'PageController@adminMessages');
$router->post('/admin/messages/{id}/toggle-read', 'PageController@adminToggleRead');
$router->get('/admin/ai', 'AdminController@aiStatus');
$router->post('/admin/ai/test', 'AdminController@apiAiTest');

// JSON API routes under /api prefix
$router->group('/api', function (Router $router): void {
    $router->post('/profile/dark-mode', 'ProfileController@apiDarkMode');
    $router->post('/profile/google/link-start', 'GoogleAuthController@apiProfileLinkStart');
    $router->post('/profile/google/disconnect', 'ProfileController@apiGoogleDisconnect');
    $router->get('/tutors', 'Api\TutorApiController@index');
    $router->post('/ai/tutor-search', 'Api\TutorApiController@aiSearch');
    $router->post('/ai/improve-text', 'Api\AiController@improveText');
    $router->get('/tutors/{id}/slots', 'TutorController@apiSlots');
    $router->get('/tutors/{id}/open-times', 'TutorController@apiOpenTimes');
    $router->get('/tutors/{id}/subscription-preview', 'TutorController@apiSubscriptionPreview');
    $router->get('/locations', 'Api\LocationApiController@children');
    $router->get('/locations/search', 'Api\LocationApiController@search');
    $router->get('/courses', 'Api\CourseApiController@index');
    $router->post('/favorites/toggle', 'FavoriteController@apiToggle');
    $router->get('/courses/{id}/reviews', 'Api\CourseApiController@reviews');
    $router->post('/courses/{id}/review', 'Api\CourseApiController@saveReview');
    $router->post('/courses/{id}/enroll', 'EnrollmentController@apiEnrollFree');
    $router->post('/checkout/{courseId}/coupon', 'EnrollmentController@apiValidateCoupon');
    $router->post('/checkout/{courseId}/pay', 'EnrollmentController@apiPay');
    $router->post('/lessons/{id}/complete', 'LearningController@apiComplete');
    $router->post('/lessons/{id}/uncomplete', 'LearningController@apiUncomplete');

    $router->get('/bookings/history', 'Api\BookingApiController@history');
    $router->post('/bookings', 'Api\BookingApiController@create');
    $router->post('/subscriptions', 'SubscriptionController@apiCreate');
    $router->post('/subscriptions/{id}/pay', 'SubscriptionController@apiPay');
    $router->post('/subscriptions/{id}/sessions/{bookingId}/complete', 'SubscriptionController@apiCompleteSession');
    $router->post('/subscriptions/{id}/sessions/{bookingId}/reschedule', 'SubscriptionController@apiRescheduleSession');
    $router->post('/subscriptions/{id}/cancel', 'SubscriptionController@apiCancel');
    $router->post('/subscriptions/{id}/study-plan', 'SubscriptionController@apiGenerateStudyPlan');
    $router->post('/subscriptions/{id}/study-plan/save', 'SubscriptionController@apiSaveStudyPlan');
    $router->post('/bookings/{id}/confirm', 'Api\BookingApiController@confirm');
    $router->post('/bookings/{id}/reject', 'Api\BookingApiController@reject');
    $router->post('/bookings/{id}/complete', 'Api\BookingApiController@complete');
    $router->post('/bookings/{id}/cancel', 'Api\BookingApiController@cancel');
    $router->post('/bookings/{id}/report', 'Api\BookingApiController@report');
    $router->post('/bookings/{id}/review', 'BookingController@apiReview');
    $router->post('/reviews', 'Api\ReviewApiController@create');

    $router->get('/notifications', 'Api\NotificationApiController@index');
    $router->post('/notifications/read', 'Api\NotificationApiController@markRead');
    $router->get('/messages/unread-count', 'MessageController@apiUnreadCount');
    $router->get('/messages/{id}', 'MessageController@apiPoll');
    $router->post('/messages/{id}', 'MessageController@apiSend');
    $router->post('/messages/{messageId}/report', 'MessageController@apiReport');

    $router->post('/tutor/profile', 'TutorDashboardController@apiUpdateProfile');
    $router->post('/tutor/type', 'TutorDashboardController@apiSaveType');
    $router->post('/tutor/locations', 'TutorDashboardController@apiSaveLocations');
    $router->get('/verify/status', 'VerificationController@apiStatus');
    $router->post('/verify/email/send', 'VerificationController@apiSendEmail');
    $router->post('/verify/phone/send', 'VerificationController@apiSendPhoneOtp');
    $router->post('/verify/phone/confirm', 'VerificationController@apiConfirmPhoneOtp');
    $router->get('/verify/documents', 'VerificationController@apiListDocuments');
    $router->post('/verify/documents', 'VerificationController@apiUploadDocument');
    $router->post('/verify/submit', 'VerificationController@apiSubmit');
    $router->get('/tutor/course-stats', 'TutorCourseController@apiCourseStats');
    $router->post('/tutor/coupons', 'CouponController@apiTutorCreate');
    $router->post('/tutor/coupons/{id}/toggle', 'CouponController@apiTutorToggle');
    $router->post('/tutor/coupons/{id}/delete', 'CouponController@apiTutorDelete');
    $router->post('/tutor/availability', 'TutorDashboardController@apiAddAvailability');
    $router->post('/tutor/availability/{id}/toggle', 'TutorDashboardController@apiToggleAvailability');
    $router->post('/tutor/availability/{id}/delete', 'TutorDashboardController@apiDeleteAvailability');

    $router->post('/slots/{id}/delete', 'Api\SlotController@delete');
    $router->post('/slots/{id}/block', 'Api\SlotController@block');
    $router->post('/slots/{id}/unblock', 'Api\SlotController@unblock');

    $router->post('/courses/{id}/submit', 'TutorCourseController@apiSubmit');
    $router->post('/courses/{id}/unpublish', 'TutorCourseController@apiUnpublish');
    $router->post('/courses/{id}/delete', 'TutorCourseController@apiDelete');
    $router->post('/courses/{id}/lessons', 'TutorLessonController@apiStore');
    $router->post('/courses/{id}/lessons/reorder', 'TutorLessonController@apiReorder');
    $router->post('/courses/{id}/lessons/{lessonId}/update', 'TutorLessonController@apiUpdate');
    $router->post('/courses/{id}/lessons/{lessonId}/delete', 'TutorLessonController@apiDelete');

    $router->get('/admin/stats', 'AdminController@apiStats');
    $router->get('/admin/verification', 'AdminVerificationController@apiList');
    $router->get('/admin/verification/{userId}', 'AdminVerificationController@apiDetail');
    $router->post('/admin/verification/{userId}/approve', 'AdminVerificationController@apiApprove');
    $router->post('/admin/verification/{userId}/reject', 'AdminVerificationController@apiReject');
    $router->post('/admin/verification/{userId}/revoke', 'AdminVerificationController@apiRevoke');
    $router->post('/admin/tutors/{id}/verify', 'AdminController@apiToggleVerifyTutor');
    $router->post('/admin/tutors/{id}/reject', 'AdminController@apiRejectTutor');
    $router->get('/admin/users', 'AdminController@apiUsers');
    $router->post('/admin/users/{id}/suspend', 'AdminController@apiSuspendUser');
    $router->post('/admin/users/{id}/reactivate', 'AdminController@apiReactivateUser');
    $router->post('/admin/users/{id}/toggle-active', 'AdminController@apiToggleUserActive');
    $router->get('/admin/subjects', 'AdminController@apiSubjects');
    $router->post('/admin/subjects', 'AdminController@apiCreateSubject');
    $router->post('/admin/subjects/{id}/update', 'AdminController@apiUpdateSubject');
    $router->post('/admin/subjects/{id}/toggle', 'AdminController@apiToggleSubject');
    $router->post('/admin/subjects/{id}/delete', 'AdminController@apiDeleteSubject');
    $router->post('/admin/subjects/{id}/approve', 'AdminController@apiApproveSubject');
    $router->post('/admin/subjects/{id}/reject', 'AdminController@apiRejectSubject');

    $router->get('/admin/institutions', 'AdminDirectoryController@apiInstitutions');
    $router->post('/admin/institutions', 'AdminDirectoryController@apiCreateInstitution');
    $router->post('/admin/institutions/{id}/update', 'AdminDirectoryController@apiUpdateInstitution');
    $router->post('/admin/institutions/{id}/toggle', 'AdminDirectoryController@apiToggleInstitution');
    $router->post('/admin/institutions/{id}/delete', 'AdminDirectoryController@apiDeleteInstitution');

    $router->get('/admin/locations', 'AdminDirectoryController@apiLocations');
    $router->post('/admin/locations', 'AdminDirectoryController@apiCreateLocation');
    $router->post('/admin/locations/{id}/rename', 'AdminDirectoryController@apiRenameLocation');
    $router->post('/admin/locations/{id}/delete', 'AdminDirectoryController@apiDeleteLocation');

    $router->get('/admin/courses', 'AdminCourseController@apiList');
    $router->get('/admin/courses/{id}', 'AdminCourseController@apiDetail');
    $router->post('/admin/courses/{id}/approve', 'AdminCourseController@apiApprove');
    $router->post('/admin/courses/{id}/reject', 'AdminCourseController@apiReject');
    $router->post('/admin/courses/{id}/unpublish', 'AdminCourseController@apiUnpublish');
    $router->post('/admin/coupons', 'CouponController@apiAdminCreate');
    $router->post('/admin/coupons/{id}/toggle', 'CouponController@apiAdminToggle');
    $router->post('/admin/coupons/{id}/delete', 'CouponController@apiAdminDelete');
});
