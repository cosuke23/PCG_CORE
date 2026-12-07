<?php

/*
 * Built-in guides of the HR assistant (TOR V5 1.10, docs/AI_ANALYTICS_AND_ASSISTANT.md).
 *
 * These describe how to use THIS system (where to click, what locks when), never HR policy:
 * entitlements, limits, deadlines and requirements come only from articles HR approves at
 * /admin/assistant/articles with their source document. Keep each guide true to the code;
 * change it in the same commit as the feature it describes.
 */

return [
    'source' => 'MEPCOM HRMIS user procedures (how this system works)',
    'effective_date' => '2026-12-09',

    'guides' => [
        'leave_filing' => [
            'title' => 'How to file a leave request',
            'hints' => "apply for leave\nfile leave\nrequest leave\nmag-leave\npaano mag file ng leave\nleave application",
            'section' => 'Leave page',
            'body' => "Open Leave. On the calendar, click the first day of your leave and then the last day. Choose the type of leave, add a reason if you want to, then send the request.\n"
                . "Your unit checker decides it. You get a notification when it is decided. Some leave types need enough credits: the page tells you if you do not have enough.\n"
                . "The number of days allowed for each type comes from the PCG directive. Ask HR if you are unsure which type applies.",
            'route' => 'leave.index', 'link' => 'Open Leave',
        ],
        'leave_credits' => [
            'title' => 'Where to see your leave credits',
            'hints' => "leave balance\nhow many leave days\nleave credits left\nremaining leave",
            'section' => 'Leave page',
            'body' => "Your credits for each kind of leave are on the Leave page. Approved leave is taken from them; credits are added as HR records them.\n"
                . "You can also ask me \"How many leave credits do I have?\" and I will read them from your record.",
            'route' => 'leave.index', 'link' => 'Open Leave',
        ],
        'documents' => [
            'title' => 'Uploading your required documents',
            'hints' => "upload documents\nrequired documents\nnbi clearance\nombudsman clearance\nsandiganbayan clearance\nwhy can't i upload\ndocuments locked",
            'section' => 'Required documents page',
            'body' => "Open Required documents. Choose each file and press Save and upload.\n"
                . "While your unit checker is reviewing your record, everything on the page is locked. After the review, accepted documents stay locked; only returned items, empty boxes and clearances past their valid-until date open again.\n"
                . "An NBI, Ombudsman or Sandiganbayan clearance needs its valid-until date, which must be today or later. Returned items show the checker's comment.",
            'route' => 'upload.documents', 'link' => 'Open Required documents',
        ],
        'files_201' => [
            'title' => 'Uploading your 201 file',
            'hints' => "201 file\nupload 201\n201 sections",
            'section' => '201 files page',
            'body' => "Open 201 files. It has 11 sections. Choose the file for each section and press Upload files.\n"
                . "The same rules as the required documents apply: while it waits for review everything is locked; after review only returned and empty sections open; every new upload goes back for review.",
            'route' => 'upload.201', 'link' => 'Open 201 files',
        ],
        'soi' => [
            'title' => 'Filling in and submitting your SOI',
            'hints' => "statement of information\nsoi\nedit soi\nchange my soi\nsoi locked\npersonal data sheet",
            'section' => 'SOI form',
            'body' => "The SOI has six steps. Each step is saved when you go to the next. On the last step you are asked whether the data is correct; answering Yes submits it.\n"
                . "After you submit, all six steps are read-only. To change something, contact your Adjutant or HR Unit Admin: they can reopen it or correct it. Your rank changes only through a promotion recorded by HR. Coast Guard awards and schooling are recorded by the Adjutant.",
            'route' => 'profile', 'link' => 'Open the SOI',
        ],
        'password' => [
            'title' => 'Password and sign-in help',
            'hints' => "forgot password\nreset password\ncannot sign in\nchange password\nnew password",
            'section' => 'Account',
            'body' => "If you cannot sign in, ask HR to email you a new password. When you sign in with it, you must choose your own password at once: at least 12 characters, with letters and numbers.\n"
                . "Never share your password, and HR will never ask you for it.",
            'route' => null, 'link' => null,
        ],
        'security' => [
            'title' => 'Sign-in code and your devices',
            'hints' => "sign in code\ntwo step\notp\ndevices\nsign out other devices\nsecurity",
            'section' => 'Sign-in and devices page',
            'body' => "On Sign-in and devices you can turn on an emailed sign-in code, so a code is needed after your password. You can also see the devices signed in to your account and sign the others out.",
            'route' => 'security', 'link' => 'Open Sign-in and devices',
        ],
        'certificates' => [
            'title' => 'Requesting a certificate of service or assignment',
            'hints' => "certificate of employment\ncertificate of service\ncertificate of assignment\ncoe\nrequest certificate",
            'section' => 'Certificates page',
            'body' => "Open Certificates, choose the kind and write the purpose. HR issues it; you can then print it. It carries a QR code anyone can scan to check it. You can have up to 3 requests waiting at a time.",
            'route' => 'certificates', 'link' => 'Open Certificates',
        ],
        'notifications' => [
            'title' => 'Notifications',
            'hints' => "notifications\nalerts\nmessages from hr",
            'section' => 'Notifications page',
            'body' => "The bell at the top shows notifications: leave decisions, document and 201 reviews, clearance reminders and SOI changes.",
            'route' => 'notifications', 'link' => 'Open Notifications',
        ],
        'mobile_app' => [
            'title' => 'The Android app',
            'hints' => "android app\nmobile app\ndownload app\napk",
            'section' => 'Android app page',
            'body' => "The PCG HRMIS Android app opens your member pages and shows notifications. You can download it from the Android app page once your SOI is submitted.",
            'route' => 'mobile.app', 'link' => 'Open Android app',
        ],
        'duties' => [
            'title' => 'Your duty schedule',
            'hints' => "duty roster\nmy duties\nduty schedule\nwhen is my duty",
            'section' => 'My duties page',
            'body' => "Your upcoming duties from the unit roster are on My duties. Ask your unit checker about changes.",
            'route' => 'duties', 'link' => 'Open My duties',
        ],
    ],
];
