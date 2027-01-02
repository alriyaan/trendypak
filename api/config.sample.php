<?php
// TrendyPak backend config — SAMPLE file.
// Hosting par is file ko copy karke "config.php" naam dein aur neeche
// wali khali jagahen apni hosting ki details se bhar dein.
// config.php kabhi kisi ko bhejni nahi hai, is mein passwords hote hain.
return [
    // Hostinger hPanel > Databases > MySQL Databases se milega
    'db_host' => 'localhost',
    'db_name' => '',   // misal: u123456789_trendypak
    'db_user' => '',   // misal: u123456789_admin
    'db_pass' => '',   // database ka password jo aap ne banate waqt rakha tha

    // Admin panel ka password — yahan apna mazboot password likhein.
    // Yahi password admin-panel.html par login ke liye lagega.
    'admin_password' => '',

    // Har naye order ki email dono address par jayegi (panel bell ke saath).
    'notify_email' => 'orders@trendypak.com, alriyaan74@gmail.com',
    'from_email' => 'orders@trendypak.com',

    // Forgot password ka reset link is email par jayega.
    'recovery_email' => 'orders@trendypak.com',
];
