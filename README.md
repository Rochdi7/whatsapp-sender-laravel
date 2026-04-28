<h1 align="center">📲 WhatsApp Sender — Laravel Edition</h1>

<p align="center">
  <b>Drive WhatsApp Desktop from a beautiful Laravel dashboard.</b><br/>
  Bulk-send personalized messages, attachments, and media — safely paced, resumable, and fully local.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/PHP-8.2+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2" />
  <img src="https://img.shields.io/badge/Windows-Desktop-0078D6?style=for-the-badge&logo=windows&logoColor=white" alt="Windows" />
  <img src="https://img.shields.io/badge/WhatsApp-Automation-25D366?style=for-the-badge&logo=whatsapp&logoColor=white" alt="WhatsApp" />
  <img src="https://img.shields.io/badge/License-MIT-22c55e?style=for-the-badge" alt="MIT" />
</p>

---

## ✨ What is this?

A **local-first WhatsApp campaign runner** built on Laravel 12. It opens **WhatsApp Desktop** on your Windows machine, types out personalized messages, attaches media, and sends — one contact at a time, with humane delays so your account stays healthy.

No third-party API. No cloud relays. Your phone, your WhatsApp, your data.

---

## 🚀 Features

- 🎯 **Bulk personalized messaging** — name, phone, custom variables per contact
- 🖼️ **Attachments support** — images, PDFs, documents straight from your machine
- ⏱️ **Smart pacing** — randomized 45–90s delays between sends to avoid throttling
- ⏯️ **Pause / Resume / Stop** — full runtime control from the UI
- 💾 **Resumable campaigns** — state persisted to disk, pick up exactly where you left off
- 📜 **Contact history** — track who's already been messaged across runs
- 🧠 **Native Windows automation** — clipboard, keystrokes, and URL protocol via PowerShell
- 🛡️ **100% local** — runs only on `localhost`, never phones home

---

## 🧱 Tech Stack

| Layer        | Tech                                              |
|--------------|---------------------------------------------------|
| Backend      | Laravel 12 · PHP 8.2+                             |
| Frontend     | Blade · Tailwind · Vite                           |
| Automation   | PowerShell · `SendKeys` · `Set-Clipboard` · `rundll32` |
| Storage      | JSON-backed `CampaignStore` (file-system)          |
| Runtime      | Symfony Process · Artisan commands · queue worker  |

---

## 📦 Installation

```bash
# 1. Clone
git clone https://github.com/Rochdi7/whatsapp-sender-laravel.git
cd whatsapp-sender-laravel

# 2. Install dependencies
composer install
npm install

# 3. Configure
cp .env.example .env
php artisan key:generate

# 4. Build assets
npm run build
```

---

## ▶️ Usage

```bash
# Start the full dev stack (server + queue + logs + vite)
composer dev
```

Then open **http://127.0.0.1:8000** and:

1. **Make sure WhatsApp Desktop is installed and signed in.**
2. Upload your contact list and write your message template.
3. Hit **Start** — sit back and watch it work. ☕

---

## 🧭 Endpoints (used by the Blade UI)

| Method | Route                | Purpose                       |
|--------|----------------------|-------------------------------|
| GET    | `/`                  | Dashboard                     |
| POST   | `/start`             | Launch a new campaign         |
| GET    | `/status`            | Live campaign progress        |
| POST   | `/pause` · `/resume` | Toggle the runner             |
| POST   | `/stop`              | Halt the active campaign      |
| GET    | `/campaigns`         | List saved campaigns          |
| POST   | `/resume-campaign`   | Continue a saved campaign     |
| GET    | `/contacted-phones`  | Audit history                 |
| DELETE | `/delete-campaign`   | Remove a campaign             |

---

## ⚠️ Disclaimer

This tool automates **your own** WhatsApp Desktop. Use it responsibly:

- Respect WhatsApp's [Terms of Service](https://www.whatsapp.com/legal/terms-of-service).
- Never spam — only message contacts who consent to receive your messages.
- The author is not liable for account restrictions resulting from misuse.

---

## 📝 License

Released under the [MIT License](https://opensource.org/licenses/MIT).

<p align="center">
  Made with ❤️ on Laravel · For makers who like things <b>local, fast, and in their control</b>.
</p>
