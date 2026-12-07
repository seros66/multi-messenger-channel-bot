# Multi-Messenger Channel Publisher Bot — PHP Telegram Bot
## ربات مدیریت کانال تلگرام با PHP و انتشار هم‌زمان در بله، ایتا و روبیکا (مولتی پیام‌رسان)

**Developer / توسعه‌دهنده:** سیروس شکاری — seros shekari ([@seros66](https://github.com/seros66))

---

## About the Project

**Multi-Messenger Channel Publisher Bot** (developed by **seros shekari** / **سیروس شکاری**) is an open-source, bilingual (**English / Persian**) PHP Telegram bot built for channel administrators who manage communities across **Telegram**, **Bale**, **Eitaa**, and **Rubika** simultaneously. Send or forward any text, photo, video, audio, voice message, or document once to this Telegram bot, and it automatically formats, watermarks, and publishes it across all four platforms.

### Features
- **Bilingual Interface (English & Persian):** Select your preferred language on `/start` and switch anytime from the main menu.
- **Simultaneous 4-Platform Broadcasting:** Publishes text and media across Telegram, Bale, Eitaa, and Rubika at once.
- **Photo Albums & Smart Grid Collage:** Sends native media albums to Telegram and Bale, while generating a high-resolution grid collage for Eitaa and Rubika.
- **Interactive Swipeable Slider Posts:** Create multi-photo carousel posts with inline navigation buttons in Telegram channels.
- **Clickable Telegram Timestamps:** Format announcements with localized interactive date/time tags (`<tg-time>`).
- **Dynamic PNG Watermarking & Test Mode:** Automatically stamps transparent PNG logos onto images with 4-corner positioning, size control (10%–20%), and a private preview mode before publishing.
- **Admin & Signature Management:** SQLite-backed Main Admin panel to manage sub-admins, set personal signatures, and receive delivery status reports.

### Quick Setup
1. Upload `bot.php` and `config.php` to an HTTPS-enabled PHP 7.4+ / 8.x server (`curl`, `pdo_sqlite`, `gd`, `mbstring` required).
2. Open `config.php` and enter your API tokens and channel IDs for Telegram, Bale, Eitaa, and Rubika.
3. Set your Telegram Webhook to `https://yourdomain.com/bot.php`.
4. Send `/start` to your bot in Telegram and select **English** or **فارسی**.

---

## درباره پروژه (ربات تلگرام با PHP و مولتی پیام‌رسان)

**ربات مدیریت کانال تلگرام با PHP و انتشار هم‌زمان در چند پیام‌رسان** (طراحی و توسعه توسط **سیروس شکاری** / **seros shekari**) یک ربات تلگرام متن‌باز و **دوزبانه (فارسی و انگلیسی)** است که برای مدیران کانال‌ها و رسانه‌ها ساخته شده است. هر متن، عکس، ویدیو، ویس، فایل صوتی یا سندی را که برای ربات ارسال کنید، به صورت خودکار و هم‌زمان در کانال‌های **تلگرام، بله، ایتا و روبیکا** منتشر می‌شود.

### قابلیت‌ها
- **رابط کاربری دوزبانه (فارسی و انگلیسی):** انتخاب زبان در ابتدای ورود (`/start`) و امکان تغییر زبان در هر لحظه از منوی اصلی.
- **انتشار هم‌زمان در ۴ پیام‌رسان (مولتی پیام‌رسان):** ارسال فوری متن و انواع فایل‌های رسانه‌ای به کانال‌های تلگرام، بله، ایتا و روبیکا.
- **ارسال آلبوم و ساخت خودکار کلاژ (Grid):** ارسال آلبوم واقعی در تلگرام و بله و ادغام خودکار عکس‌ها در قالب یک تصویر شبکه‌ای برای ایتا و روبیکا.
- **پست اسلایدی (ورق‌زن):** ارسال گالری عکس با دکمه‌های شیشه‌ای ورق‌زدن در کانال تلگرام.
- **واترمارک هوشمند PNG و حالت آزمایشی:** درج خودکار لوگوی شفاف روی عکس‌ها با تنظیم موقعیت (۴ گوشه)، اندازه (۱۰ تا ۲۰ درصد) و پیش‌نمایش خصوصی در **حالت آزمایشی** قبل از انتشار.
- **مدیریت ادمین‌ها و امضای شخصی:** پنل مدیریت ادمین اصلی با دیتابیس SQLite برای افزودن یا حذف ادمین‌ها، ثبت امضای اختصاصی و دریافت گزارش وضعیت ارسال.

### راهنمای نصب سریع
1. دو فایل `bot.php` و `config.php` را روی یک هاست دارای HTTPS و PHP 7.4 یا بالاتر آپلود کنید.
2. فایل `config.php` را باز کرده و توکن‌ها و شناسه کانال‌های تلگرام، بله، ایتا و روبیکا را در آن وارد کنید.
3. وب‌هوک تلگرام را روی آدرس فایل `bot.php` تنظیم کنید.
4. دستور `/start` را در ربات ارسال کرده و زبان فارسی یا انگلیسی را انتخاب کنید.

---

## License
Licensed under the **MIT License** — Copyright (c) 2026 seros shekari (سیروس شکاری).
