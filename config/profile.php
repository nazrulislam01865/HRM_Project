<?php

// Field definitions for the employee profile: key => [label, required, type]
// Types: text, email, url, textarea, phone (dialling-code picker, saved as +<code><number>), country (config/countries.php).
return [
    'sections' => [
        'Basic and contact information' => [
            'full_legal_name' => ['Full legal name', true, 'text'],
            'preferred_name' => ['Preferred name', false, 'text'],
            'personal_email' => ['Personal email', true, 'email'],
            'personal_phone' => ['Personal phone', true, 'phone'],
            'whatsapp' => ['WhatsApp number', false, 'phone'],
            'local_name' => ['Name in local script', false, 'text'],
            'alt_phone' => ['Alternate phone', false, 'phone'],
        ],
        'Present Address' => [
            'present_street' => ['Street address', true, 'text'],
            'present_city' => ['City', true, 'text'],
            'present_state' => ['State / province / division', false, 'text'],
            'present_postal' => ['Postal code', false, 'text'],
            'present_country' => ['Country of residence', true, 'country'],
            'present_line2' => ['Address line 2', false, 'text'],
        ],
        'Permanent Address' => [
            'perm_street' => ['Street address', true, 'text'],
            'perm_line2' => ['Address line 2', false, 'text'],
            'perm_city' => ['City', true, 'text'],
            'perm_state' => ['State / province / division', false, 'text'],
            'perm_postal' => ['Postal code', false, 'text'],
            'perm_country' => ['Country', true, 'country'],
        ],
        'Emergency contact' => [
            'emergency_name' => ['Emergency contact name', true, 'text'],
            'emergency_relationship' => ['Emergency contact relationship', true, 'text'],
            'emergency_phone' => ['Emergency contact phone', true, 'phone'],
            'emergency_email' => ['Emergency contact email', false, 'email'],
        ],
        'Professional summary and links' => [
            'headline' => ['Professional headline', false, 'text'],
            'summary' => ['Professional summary', false, 'textarea'],
            'portfolio_url' => ['Portfolio or website URL', false, 'url'],
            'profile_url' => ['Professional profile URL', false, 'url'],
        ],
        'Skills, credentials and languages' => [
            'skills' => ['Skills and tools', false, 'textarea'],
            'languages' => ['Languages and proficiency', false, 'textarea'],
            'licenses' => ['Licenses and certifications', false, 'textarea'],
            'courses' => ['Courses and training', false, 'textarea'],
        ],
        'Projects and achievements' => [
            'projects' => ['Selected projects and contributions', false, 'textarea'],
            'honors' => ['Honors and awards', false, 'textarea'],
            'volunteer' => ['Volunteer experience', false, 'textarea'],
        ],
    ],
];
