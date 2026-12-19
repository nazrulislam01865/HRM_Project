<?php

/*
| Languages an admin can add without typing technical details.
|
| tag     BCP 47 language tag (saved as the language code)
| name    English name; native: the name in the language itself (Unicode CLDR)
| script  ISO 15924 writing system; direction is worked out from it
| digits  CLDR default numbering system (latn = 0-9)
| slug    first part of the public address (/fr, /zh-cn)
| short   label of the language button
| prompt  how the translator is told the language (variant and region)
| font    a font that has the script, or null when system fonts are fine
| demo    marker of the free demo translator
|
| Native names and digits were taken from ICU (CLDR data). A project may add
| or change entries by publishing this file (tag: translation-engine-catalogue).
*/

return [
    'en' => ['name' => 'English', 'native' => 'English', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'en', 'short' => 'EN', 'prompt' => 'English', 'font' => null],
    'bn' => ['name' => 'Bangla', 'native' => 'বাংলা', 'script' => 'Beng', 'digits' => 'beng', 'slug' => 'bn', 'short' => 'বাং', 'prompt' => 'Bangla (Bengali script, as used in Bangladesh)', 'font' => 'Noto Sans Bengali', 'demo' => 'বাংলা ডেমো'],
    'zh-CN' => ['name' => 'Chinese (Simplified)', 'native' => '简体中文', 'script' => 'Hans', 'html' => 'zh-Hans', 'digits' => 'latn', 'slug' => 'zh-cn', 'short' => '中文', 'prompt' => 'Simplified Chinese (Mainland China)', 'font' => null, 'demo' => '中文演示'],
    'zh-TW' => ['name' => 'Chinese (Traditional)', 'native' => '繁體中文', 'script' => 'Hant', 'html' => 'zh-Hant', 'digits' => 'latn', 'slug' => 'zh-tw', 'short' => '繁中', 'prompt' => 'Traditional Chinese (Taiwan)', 'font' => null, 'demo' => '中文示範'],
    'ar' => ['name' => 'Arabic', 'native' => 'العربية', 'script' => 'Arab', 'digits' => 'latn', 'slug' => 'ar', 'short' => 'عربي', 'prompt' => 'Modern Standard Arabic', 'font' => 'Noto Sans Arabic'],
    'fr' => ['name' => 'French', 'native' => 'Français', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'fr', 'short' => 'FR', 'prompt' => 'French (France)', 'font' => null],
    'de' => ['name' => 'German', 'native' => 'Deutsch', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'de', 'short' => 'DE', 'prompt' => 'German (Germany)', 'font' => null],
    'es' => ['name' => 'Spanish', 'native' => 'Español', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'es', 'short' => 'ES', 'prompt' => 'Spanish (Spain)', 'font' => null],
    'pt-BR' => ['name' => 'Portuguese (Brazil)', 'native' => 'Português (Brasil)', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'pt-br', 'short' => 'PT', 'prompt' => 'Brazilian Portuguese', 'font' => null],
    'pt-PT' => ['name' => 'Portuguese (Portugal)', 'native' => 'Português (Portugal)', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'pt-pt', 'short' => 'PT', 'prompt' => 'European Portuguese (Portugal)', 'font' => null],
    'it' => ['name' => 'Italian', 'native' => 'Italiano', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'it', 'short' => 'IT', 'prompt' => 'Italian', 'font' => null],
    'nl' => ['name' => 'Dutch', 'native' => 'Nederlands', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'nl', 'short' => 'NL', 'prompt' => 'Dutch (Netherlands)', 'font' => null],
    'ru' => ['name' => 'Russian', 'native' => 'Русский', 'script' => 'Cyrl', 'digits' => 'latn', 'slug' => 'ru', 'short' => 'RU', 'prompt' => 'Russian', 'font' => null],
    'uk' => ['name' => 'Ukrainian', 'native' => 'Українська', 'script' => 'Cyrl', 'digits' => 'latn', 'slug' => 'uk', 'short' => 'UK', 'prompt' => 'Ukrainian', 'font' => null],
    'pl' => ['name' => 'Polish', 'native' => 'Polski', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'pl', 'short' => 'PL', 'prompt' => 'Polish', 'font' => null],
    'tr' => ['name' => 'Turkish', 'native' => 'Türkçe', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'tr', 'short' => 'TR', 'prompt' => 'Turkish', 'font' => null],
    'ja' => ['name' => 'Japanese', 'native' => '日本語', 'script' => 'Jpan', 'digits' => 'latn', 'slug' => 'ja', 'short' => '日本語', 'prompt' => 'Japanese', 'font' => 'Noto Sans JP'],
    'ko' => ['name' => 'Korean', 'native' => '한국어', 'script' => 'Kore', 'digits' => 'latn', 'slug' => 'ko', 'short' => '한국어', 'prompt' => 'Korean (South Korea)', 'font' => 'Noto Sans KR'],
    'hi' => ['name' => 'Hindi', 'native' => 'हिन्दी', 'script' => 'Deva', 'digits' => 'latn', 'slug' => 'hi', 'short' => 'हिं', 'prompt' => 'Hindi (Devanagari script)', 'font' => 'Noto Sans Devanagari'],
    'ur' => ['name' => 'Urdu', 'native' => 'اردو', 'script' => 'Arab', 'digits' => 'latn', 'slug' => 'ur', 'short' => 'اردو', 'prompt' => 'Urdu (Pakistan)', 'font' => 'Noto Nastaliq Urdu'],
    'fa' => ['name' => 'Persian', 'native' => 'فارسی', 'script' => 'Arab', 'digits' => 'arabext', 'slug' => 'fa', 'short' => 'فا', 'prompt' => 'Persian (Iran)', 'font' => 'Noto Sans Arabic'],
    'ps' => ['name' => 'Pashto', 'native' => 'پښتو', 'script' => 'Arab', 'digits' => 'arabext', 'slug' => 'ps', 'short' => 'پښتو', 'prompt' => 'Pashto (Afghanistan)', 'font' => 'Noto Sans Arabic'],
    'he' => ['name' => 'Hebrew', 'native' => 'עברית', 'script' => 'Hebr', 'digits' => 'latn', 'slug' => 'he', 'short' => 'עב', 'prompt' => 'Hebrew', 'font' => 'Noto Sans Hebrew'],
    'ms' => ['name' => 'Malay', 'native' => 'Bahasa Melayu', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'ms', 'short' => 'MS', 'prompt' => 'Malay (Malaysia)', 'font' => null],
    'id' => ['name' => 'Indonesian', 'native' => 'Bahasa Indonesia', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'id', 'short' => 'ID', 'prompt' => 'Indonesian', 'font' => null],
    'fil' => ['name' => 'Filipino', 'native' => 'Filipino', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'fil', 'short' => 'FIL', 'prompt' => 'Filipino (Tagalog)', 'font' => null],
    'vi' => ['name' => 'Vietnamese', 'native' => 'Tiếng Việt', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'vi', 'short' => 'VI', 'prompt' => 'Vietnamese', 'font' => null],
    'th' => ['name' => 'Thai', 'native' => 'ไทย', 'script' => 'Thai', 'digits' => 'latn', 'slug' => 'th', 'short' => 'ไทย', 'prompt' => 'Thai', 'font' => 'Noto Sans Thai'],
    'my' => ['name' => 'Burmese', 'native' => 'မြန်မာ', 'script' => 'Mymr', 'digits' => 'mymr', 'slug' => 'my', 'short' => 'မြန်မာ', 'prompt' => 'Burmese (Myanmar)', 'font' => 'Noto Sans Myanmar'],
    'km' => ['name' => 'Khmer', 'native' => 'ខ្មែរ', 'script' => 'Khmr', 'digits' => 'latn', 'slug' => 'km', 'short' => 'ខ្មែរ', 'prompt' => 'Khmer (Cambodia)', 'font' => 'Noto Sans Khmer'],
    'si' => ['name' => 'Sinhala', 'native' => 'සිංහල', 'script' => 'Sinh', 'digits' => 'latn', 'slug' => 'si', 'short' => 'සිං', 'prompt' => 'Sinhala (Sri Lanka)', 'font' => 'Noto Sans Sinhala'],
    'ne' => ['name' => 'Nepali', 'native' => 'नेपाली', 'script' => 'Deva', 'digits' => 'deva', 'slug' => 'ne', 'short' => 'ने', 'prompt' => 'Nepali (Nepal)', 'font' => 'Noto Sans Devanagari'],
    'mr' => ['name' => 'Marathi', 'native' => 'मराठी', 'script' => 'Deva', 'digits' => 'deva', 'slug' => 'mr', 'short' => 'मरा', 'prompt' => 'Marathi', 'font' => 'Noto Sans Devanagari'],
    'ta' => ['name' => 'Tamil', 'native' => 'தமிழ்', 'script' => 'Taml', 'digits' => 'latn', 'slug' => 'ta', 'short' => 'தமி', 'prompt' => 'Tamil', 'font' => 'Noto Sans Tamil'],
    'te' => ['name' => 'Telugu', 'native' => 'తెలుగు', 'script' => 'Telu', 'digits' => 'latn', 'slug' => 'te', 'short' => 'తెలు', 'prompt' => 'Telugu', 'font' => 'Noto Sans Telugu'],
    'pa' => ['name' => 'Punjabi', 'native' => 'ਪੰਜਾਬੀ', 'script' => 'Guru', 'digits' => 'latn', 'slug' => 'pa', 'short' => 'ਪੰਜਾ', 'prompt' => 'Punjabi (Gurmukhi script, India)', 'font' => 'Noto Sans Gurmukhi'],
    'gu' => ['name' => 'Gujarati', 'native' => 'ગુજરાતી', 'script' => 'Gujr', 'digits' => 'latn', 'slug' => 'gu', 'short' => 'ગુજ', 'prompt' => 'Gujarati', 'font' => 'Noto Sans Gujarati'],
    'ml' => ['name' => 'Malayalam', 'native' => 'മലയാളം', 'script' => 'Mlym', 'digits' => 'latn', 'slug' => 'ml', 'short' => 'മല', 'prompt' => 'Malayalam', 'font' => 'Noto Sans Malayalam'],
    'kn' => ['name' => 'Kannada', 'native' => 'ಕನ್ನಡ', 'script' => 'Knda', 'digits' => 'latn', 'slug' => 'kn', 'short' => 'ಕನ್ನ', 'prompt' => 'Kannada', 'font' => 'Noto Sans Kannada'],
    'sw' => ['name' => 'Swahili', 'native' => 'Kiswahili', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'sw', 'short' => 'SW', 'prompt' => 'Swahili (East Africa)', 'font' => null],
    'am' => ['name' => 'Amharic', 'native' => 'አማርኛ', 'script' => 'Ethi', 'digits' => 'latn', 'slug' => 'am', 'short' => 'አማ', 'prompt' => 'Amharic (Ethiopia)', 'font' => 'Noto Sans Ethiopic'],
    'el' => ['name' => 'Greek', 'native' => 'Ελληνικά', 'script' => 'Grek', 'digits' => 'latn', 'slug' => 'el', 'short' => 'ΕΛ', 'prompt' => 'Modern Greek', 'font' => null],
    'sv' => ['name' => 'Swedish', 'native' => 'Svenska', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'sv', 'short' => 'SV', 'prompt' => 'Swedish', 'font' => null],
    'da' => ['name' => 'Danish', 'native' => 'Dansk', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'da', 'short' => 'DA', 'prompt' => 'Danish', 'font' => null],
    'nb' => ['name' => 'Norwegian Bokmål', 'native' => 'Norsk bokmål', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'nb', 'short' => 'NB', 'prompt' => 'Norwegian Bokmål', 'font' => null],
    'fi' => ['name' => 'Finnish', 'native' => 'Suomi', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'fi', 'short' => 'FI', 'prompt' => 'Finnish', 'font' => null],
    'cs' => ['name' => 'Czech', 'native' => 'Čeština', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'cs', 'short' => 'CS', 'prompt' => 'Czech', 'font' => null],
    'ro' => ['name' => 'Romanian', 'native' => 'Română', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'ro', 'short' => 'RO', 'prompt' => 'Romanian', 'font' => null],
    'hu' => ['name' => 'Hungarian', 'native' => 'Magyar', 'script' => 'Latn', 'digits' => 'latn', 'slug' => 'hu', 'short' => 'HU', 'prompt' => 'Hungarian', 'font' => null],
];
