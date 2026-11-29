<?php
/* Mail settings (used for password-reset e-mails).
 *
 * 1) Copy this file to  config/mail.local.php  and fill in the two values below.
 * 2) 'username' is the Gmail address that will SEND the mail (use a separate account for the project).
 * 3) 'password' is a Google App Password, NOT the normal Gmail password:
 *      Google Account -> Security -> turn on 2-Step Verification -> App passwords -> create one called "SpendWise".
 *
 * mail.local.php must never be shared or uploaded to GitHub (add it to .gitignore). This folder is also closed to browsers.
 */
return [
    'username'  => 'your.project.account@gmail.com',
    'password'  => 'abcd efgh ijkl mnop',
    'from_name' => 'SpendWise',
];
