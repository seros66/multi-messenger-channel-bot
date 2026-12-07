# Multi-Messenger Channel Publisher Bot (Telegram, Bale, Eitaa, Rubika)
## ربات تلگرام مدیریت و انتشار هم‌زمان محتوا در کانال‌های تلگرام، بله، ایتا و روبیکا

**Author / توسعه‌دهنده:** seros shekari ([@seros66](https://github.com/seros66))

---

## English Overview

**Multi-Messenger Channel Publisher Bot** is an open-source, bilingual (**English / Persian**) PHP Telegram bot built for channel administrators who manage communities across multiple messaging platforms simultaneously. Instead of manually posting content four times, simply send or forward your message once to the Telegram bot, and it automatically formats, watermarks, and broadcasts it to **Telegram**, **Bale**, **Eitaa**, and **Rubika** channels.

### Key Capabilities
- **Bilingual User Interface (English & Persian):** Select your preferred language upon starting the bot (`/start`) and switch languages anytime from the main menu.
- **Simultaneous 4-Platform Broadcasting:** Publishes text, photos, videos, audio, voice notes, and documents across Telegram, Bale, Eitaa, and Rubika at the same time.
- **Smart Photo Albums & Auto Grid Collage:** Sends native media groups to Telegram and Bale, while automatically merging multiple photos into a clean grid collage image for Eitaa and Rubika.
- **Interactive Swipeable Carousel Posts:** Create multi-photo slider posts with inline navigation buttons (`◀️` / `▶️`) in Telegram channels.
- **Clickable Telegram Timestamps:** Format announcements with interactive localized date/time tags.
- **Dynamic PNG Watermarking & Test Mode:** Automatically stamps a transparent PNG logo onto images with configurable corner placement, size (10%–20%), and a private **Test Mode** preview before going live.
- **SQLite Admin & Signature Control:** Role-based Main Admin panel to add/remove sub-admins, set personal post signatures, and receive instant delivery status reports.

### Quick Installation
1. Upload the files to an HTTPS-enabled PHP 7.4+ / 8.x server (`curl`, `pdo_sqlite`, `gd`, `mbstring` required).
2. Rename `config.example.php` to `config.php` and enter your API tokens and channel IDs.
3. Set your Telegram Webhook to `https://yourdomain.com/bot/bot.php`.
4. Send `/start` to your bot in Telegram, choose **English** or **فارسی**, and start managing your channels.

---

## معرفی کامل به زبان فارسی

**ربات مدیریت و انتشار هم‌زمان کانال (Multi-Messenger Channel Publisher Bot)** یک ربات تلگرام متن‌باز و **دوزبانه (فارسی و انگلیسی)** نوشته‌شده با زبان PHP است که برای مدیران کانال‌ها و رسانه‌ها طراحی شده است. با استفاده از این ربات، هر متن، عکس، ویدیو، ویس، فایل صوتی یا سندی را که برای ربات بفرستید، به صورت خودکار و هم‌زمان در کانال‌های **تلگرام، بله، ایتا و روبیکا** منتشر می‌شود.

### امکانات و قابلیت‌های اصلی
- **رابط کاربری دوزبانه (فارسی و انگلیسی):** انتخاب زبان در ابتدای ورود (`/start`) و امکان تغییر زبان در هر لحظه از منوی اصلی.
- **انتشار هم‌زمان در ۴ پیام‌رسان:** ارسال فوری متن و انواع فایل‌های رسانه‌ای به کانال‌های تلگرام، بله، ایتا و روبیکا با یک کلیک.
- **ارسال آلبوم و ساخت خودکار کلاژ (Grid):** ارسال آلبوم واقعی در تلگرام و بله و چسباندن خودکار عکس‌ها در قالب یک تصویر شبکه‌ای باکیفیت برای ایتا و روبیکا.
- **پست اسلایدی (ورق‌زن):** ارسال گالری عکس با دکمه‌های شیشه‌ای ورق‌زدن در کانال تلگرام.
- **واترمارک هوشمند PNG و حالت آزمایشی:** درج خودکار لوگوی شفاف روی عکس‌ها با امکان تنظیم موقعیت (۴ گوشه تصویر)، اندازه (۱۰ تا ۲۰ درصد) و پیش‌نمایش خصوصی در **حالت آزمایشی** قبل از انتشار عمومی.
- **مدیریت ادمین‌ها و امضای شخصی:** پنل مدیریت ادمین اصلی برای افزودن یا حذف ادمین‌های دیگر، ثبت امضای اختصاصی برای هر ادمین و دریافت گزارش وضعیت ارسال به هر پیام‌رسان.

### راهنمای نصب سریع
1. فایل‌های پروژه را روی یک هاست لینوکس دارای HTTPS و PHP 7.4 یا بالاتر آپلود کنید.
2. نام فایل `config.example.php` را به `config.php` تغییر دهید و توکن‌ها و شناسه کانال‌های تلگرام، بله، ایتا و روبیکا را در آن وارد کنید.
3. وب‌هوک تلگرام را روی آدرس فایل `bot.php` تنظیم کنید.
4. دستور `/start` را در ربات ارسال کرده و زبان فارسی یا انگلیسی را انتخاب کنید.

---

## License
Open-source under the **MIT License** — Copyright (c) 2026 seros shekari.
