<?php

/*
 * One message per error code (API reference §2 plus the codes this
 * installation adds). The API sends the code with every error; these
 * messages are what a caller without its own translations shows.
 */
return [
    // Authentication
    'AUTH_UNAUTHENTICATED' => 'Please sign in to continue.',
    'AUTH_INVALID_CREDENTIALS' => 'The sign-in details are not correct.',
    'AUTH_ACCOUNT_LOCKED' => 'Too many failed attempts. Try again in :minutes minute(s).',
    'AUTH_ACCOUNT_INACTIVE' => 'This account is not active.',
    'AUTH_ROLE_INACTIVE' => 'The role this account uses is switched off.',
    'AUTH_2FA_REQUIRED' => 'A two-factor verification code is required.',
    'AUTH_2FA_INVALID' => 'The verification code is not correct.',
    'AUTH_2FA_CHALLENGE_EXPIRED' => 'This sign-in step has expired. Sign in again.',
    'AUTH_2FA_SETUP_REQUIRED' => 'Your role requires two-factor sign-in. Set it up to continue.',
    'AUTH_2FA_ALREADY_ENABLED' => 'Two-factor sign-in is already on.',
    'AUTH_2FA_NOT_ENABLED' => 'Two-factor sign-in is not on.',
    'AUTH_2FA_NOT_STARTED' => 'Start setting up two-factor sign-in first.',
    'AUTH_2FA_REQUIRED_BY_ROLE' => 'Your role requires two-factor sign-in, so it cannot be switched off.',
    'AUTH_TOKEN_EXPIRED' => 'Your session has ended. Sign in again.',
    'AUTH_PASSWORD_CHANGE_REQUIRED' => 'You must change your password before continuing.',
    'AUTH_PASSWORD_REUSED' => 'This password was used recently. Choose a different one.',
    'AUTH_CURRENT_PASSWORD_INVALID' => 'The current password is not correct.',
    'AUTH_STEP_UP_REQUIRED' => 'Confirm it is you to continue.',
    'AUTH_STEP_UP_INVALID' => 'The confirmation is not correct.',
    'AUTH_SESSION_NOT_FOUND' => 'That session no longer exists.',
    'AUTH_IMPERSONATION_NOT_ALLOWED' => 'You cannot sign in as this account.',
    'AUTH_NOT_IMPERSONATING' => 'You are not signed in as another account.',
    'AUTH_OTP_INVALID' => 'The code is not correct.',
    'AUTH_OTP_EXPIRED' => 'The code has expired. Request a new one.',
    'AUTH_OTP_ATTEMPTS_EXCEEDED' => 'Too many wrong codes. Request a new one.',
    'AUTH_EMAIL_TAKEN' => 'This e-mail is already registered.',

    // Accounts and roles
    'USR_PROTECTED_ACCOUNT' => 'The founding administrator cannot be deactivated, deleted or moved to another role.',
    'USR_SELF_TARGET' => 'You cannot do this to your own account.',
    'USR_LAST_ADMIN' => 'This is the only active administrator.',
    'USR_HAS_DEPENDENTS' => 'This account still teaches sections.',
    'USR_SCOPE_INVALID' => 'This role cannot be given that scope.',
    'USR_PRIMARY_ROLE_MISSING' => 'The primary role must be one of the roles assigned.',
    'USR_NOT_LOCKED' => 'This account is not locked.',
    'ROL_CODE_LOCKED' => 'The code of a system role cannot be changed.',
    'ROL_SCOPE_LOCKED' => 'The scope of a system role cannot be changed.',
    'ROL_LOCKOUT' => 'This role must stay active and keep permission to manage roles.',
    'ROL_SYSTEM' => 'System roles cannot be deleted.',
    'ROL_IN_USE' => 'Move the users of this role to another role first.',

    // General
    'GEN_VALIDATION_FAILED' => 'Some of the information entered is not valid.',
    'GEN_NOT_FOUND' => 'The item was not found.',
    'GEN_FORBIDDEN' => 'You do not have permission to do this.',
    'GEN_FORBIDDEN_SCOPE' => 'This is outside the scope of your role.',
    'GEN_INVALID_TRANSITION' => 'This status change is not allowed.',
    'GEN_STALE_VERSION' => 'Someone else changed this in the meantime. Reload and try again.',
    'GEN_IDEMPOTENCY_CONFLICT' => 'This request was already sent with different content.',
    'GEN_WINDOW_CLOSED' => 'The period for this is closed.',
    'GEN_FILE_REJECTED' => 'The file was rejected.',
    'GEN_MAINTENANCE' => 'The system is under maintenance. Please try again later.',
    'GEN_TOO_MANY_REQUESTS' => 'Too many requests. Please wait a moment and try again.',
    'GEN_BAD_REQUEST' => 'The request is not valid.',
    'GEN_METHOD_NOT_ALLOWED' => 'This action is not supported here.',
    'GEN_CONFLICT' => 'This conflicts with the current state.',
    'GEN_LOCKED' => 'This item is locked.',
    'GEN_MAIL_FAILED' => 'The e-mail could not be sent. Check the mail settings.',
    'GEN_SERVER_ERROR' => 'Something went wrong on the server.',
    'GEN_HTTP_ERROR' => 'The request could not be completed.',

    // System (settings, backups, imports, exports)
    'SYS_MAINTENANCE_REQUIRED' => 'Switch on maintenance mode before restoring.',
    'SYS_BACKUP_UNAVAILABLE' => 'This backup is no longer kept on the server.',
    'SYS_BACKUP_DAMAGED' => 'The backup file is damaged or was changed after it was saved, so it cannot be used.',
    'SYS_BACKUP_FAILED' => 'The backup could not be completed.',
    'SYS_RESTORE_FAILED' => 'The restore did not complete. A safety copy was taken before it started.',
    'IMP_TYPE_UNKNOWN' => 'This kind of import does not exist.',
    'IMP_UNREADABLE' => 'The file could not be read. Use an Excel (xlsx) or CSV file.',
    'IMP_EMPTY' => 'The file has no rows under its header row.',
    'IMP_TOO_MANY_ROWS' => 'The file is larger than allowed (:max_rows rows). Split it into smaller files.',
    'IMP_MAPPING_INCOMPLETE' => 'Match every required column before checking.',
    'IMP_MAPPING_DUPLICATE' => 'One file column is matched to more than one field.',
    'IMP_NOT_VALIDATED' => 'Check the file before importing it.',
    'IMP_NO_VALID_ROWS' => 'There are no valid rows to import.',
    'IMP_CLOSED' => 'This import is finished or cancelled.',

    'SCH_TOO_MANY_CONSTRAINTS' => 'There are more scheduling rules than allowed (:max). Remove some before saving.',
    'EXP_TYPE_UNKNOWN' => 'This kind of export does not exist.',
    'EXP_FAILED' => 'The export file could not be made.',
    'EXP_NOT_READY' => 'The export file is not ready yet.',
    'EXP_EXPIRED' => 'This file is no longer kept. Export it again.',

    // Scheduling
    'SCH_VERSION_NOT_EDITABLE' => 'This timetable version is not a draft.',
    'SCH_HARD_CONFLICTS_REMAIN' => 'Hard conflicts remain and must be resolved first.',
    'SCH_ROOM_OCCUPIED' => 'The room is already in use at that time.',
    'SCH_INSTRUCTOR_BUSY' => 'The instructor is already teaching at that time.',
    'SCH_INSTRUCTOR_UNAVAILABLE' => "This is outside the instructor's availability.",
    'SCH_ROOM_CAPACITY' => 'The room is smaller than the section.',
    'SCH_ROOM_TYPE_MISMATCH' => 'The room type does not suit this component.',
    'SCH_LOAD_EXCEEDED' => "The instructor's weekly load would be exceeded.",
    'SCH_ENGINE_UNAVAILABLE' => 'The optimisation engine is not available.',
    'SCH_INFEASIBLE' => 'No timetable satisfies every hard constraint.',

    // Enrolment
    'ENR_WINDOW_CLOSED' => 'The registration window is closed.',
    'ENR_NOT_IN_PRIORITY_GROUP' => 'Your registration group has not opened yet.',
    'ENR_STUDENT_INACTIVE' => 'Your student status does not allow registration.',
    'ENR_HOLD_FINANCIAL' => 'A financial hold prevents registration.',
    'ENR_HOLD_ACADEMIC' => 'An academic hold prevents registration.',
    'ENR_HOLD_LIBRARY' => 'A library hold prevents registration.',
    'ENR_HOLD_DISCIPLINARY' => 'A disciplinary hold prevents registration.',
    'ENR_CLEARANCE_REQUIRED' => "Your advisor's clearance is required.",
    'ENR_COURSE_NOT_OFFERED' => 'The course is not offered this semester.',
    'ENR_ALREADY_ENROLLED' => 'You are already registered in this course.',
    'ENR_ALREADY_PASSED' => 'You have already passed this course.',
    'ENR_PREREQUISITE_MISSING' => 'A prerequisite is missing.',
    'ENR_COREQUISITE_MISSING' => 'A co-requisite is missing.',
    'ENR_COMPONENT_MISSING' => 'A required component (theory or lab) is missing.',
    'ENR_SECTION_RESTRICTED' => 'This section is reserved for another program or level.',
    'ENR_SECTION_FULL' => 'There are no seats left in this section.',
    'ENR_SECTION_CLOSED' => 'This section is closed or cancelled.',
    'ENR_TIME_CONFLICT' => 'This section clashes with another course.',
    'ENR_EXAM_CONFLICT' => 'The final exams of these courses clash.',
    'ENR_CREDIT_MAX_EXCEEDED' => 'This exceeds your maximum credit hours.',
    'ENR_CREDIT_MIN_NOT_MET' => 'This is below your minimum credit hours.',
    'ENR_WAITLIST_FULL' => 'The waiting list is full.',
    'ENR_WAITLIST_LIMIT' => 'You have reached your waiting-list limit.',
    'ENR_WAITLIST_OFFER_EXPIRED' => 'The seat offer has expired.',
    'ENR_DROP_WINDOW_CLOSED' => 'The drop period has ended.',
    'ENR_DROP_BELOW_MIN' => 'Dropping this would take you below the minimum hours.',
    'ENR_CART_EXPIRED' => 'Your cart has expired. Check it again.',

    // Attendance
    'ATT_SESSION_LOCKED' => 'Attendance for this session can no longer be changed.',
    'ATT_QR_EXPIRED' => 'The code has expired.',
    'ATT_QR_INVALID' => 'The code is not valid.',
    'ATT_NOT_ENROLLED' => 'You are not enrolled in this section.',

    // Quizzes
    'QUZ_NOT_OPEN' => 'This quiz is not open now.',
    'QUZ_ATTEMPTS_EXHAUSTED' => 'You have used all your attempts.',
    'QUZ_ATTEMPT_EXPIRED' => 'The attempt time is over.',
    'QUZ_ALREADY_SUBMITTED' => 'The attempt was already submitted.',

    // Grades
    'GRD_SHEET_NOT_EDITABLE' => 'The grade sheet cannot be changed in its current stage.',
    'GRD_WEIGHTS_INVALID' => 'The component weights must add up to 100.',
    'GRD_MARK_OUT_OF_RANGE' => 'The mark is out of range.',
    'GRD_INCOMPLETE_MARKS' => 'Some marks are missing and not flagged.',
    'GRD_MISMATCH_UNRESOLVED' => 'Double-entry differences are not resolved.',
    'GRD_ALREADY_PUBLISHED' => 'The grades are published. Use a change request.',
    'GRD_CHANGE_REQUIRES_DEAN' => "This change needs the dean's approval.",

    // Exams
    'EXM_SLOT_CONFLICT' => 'This clashes with another exam for shared students.',
    'EXM_ROOM_CAPACITY' => 'The exam rooms are not large enough.',
    'EXM_PROCTOR_BUSY' => 'The proctor is already assigned at that time.',
    'EXM_NOT_PUBLISHED' => 'The exam timetable is not published.',
    'EXM_STUDENT_DEPRIVED' => 'The student is barred from this exam.',

    // Students
    'STD_ID_SEQUENCE_EXHAUSTED' => 'The university number sequence is exhausted.',
    'STD_ID_IMMUTABLE' => 'The university number cannot be changed.',

    // Admission
    'ADM_CYCLE_CLOSED' => 'The admission cycle is closed.',
    'ADM_DUPLICATE_APPLICATION' => 'You already have an application in this cycle.',
    'ADM_DOCUMENTS_MISSING' => 'Required documents are missing.',
    'ADM_OFFER_EXPIRED' => 'The offer has expired.',
    'ADM_CAPACITY_REACHED' => 'The program is full.',

    // Finance
    'FIN_INVOICE_NOT_PAYABLE' => 'The invoice is paid or cancelled.',
    'FIN_AMOUNT_INVALID' => 'The amount is not valid.',
    'FIN_GATEWAY_ERROR' => 'The payment gateway returned an error.',
    'FIN_WEBHOOK_SIGNATURE_INVALID' => 'The signature is not valid.',
    'FIN_REFUND_NOT_ALLOWED' => 'A refund is not allowed for this payment.',

    // Library
    'LIB_COPY_UNAVAILABLE' => 'This copy is not available.',
    'LIB_LOAN_LIMIT_REACHED' => 'You have reached your loan limit.',
    'LIB_RENEWAL_NOT_ALLOWED' => 'This loan cannot be renewed.',
    'LIB_HAS_OVERDUE' => 'You have overdue items.',

    // HR
    'HR_INSUFFICIENT_BALANCE' => 'The leave balance is not enough.',
    'HR_LEAVE_OVERLAP' => 'This overlaps another leave.',
    'HR_NOTICE_PERIOD' => 'This is shorter than the required notice.',

    // Requests
    'REQ_TYPE_INACTIVE' => 'This request type is not available.',
    'REQ_DUPLICATE_PENDING' => 'You already have a similar pending request.',
    'REQ_NOT_ASSIGNED' => 'This request is not assigned to you.',

    // Evaluations
    'EVL_ALREADY_SUBMITTED' => 'You have already submitted this evaluation.',
    'EVL_CLOSED' => 'The evaluation is closed.',
    'EVL_INSUFFICIENT_RESPONSES' => 'There are too few responses to show results.',
];
