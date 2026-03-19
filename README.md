# AI-Powered Invoice to Excel Converter

A high-performance PHP tool that leverages **Google Gemini AI** to extract structured data from invoice images and PDFs, automatically mapping them to internal material codes and exporting the results into standardized Excel templates.

## 📖 Business Context & Origin (Why this was built)

> **Real-world Impact:** This project was born from a direct business need. It successfully **reduced 60% of the repetitive, manual workload** for a data-entry employee. 

By automating the tedious process of reading vendor invoices and typing them into inventory Excel sheets, this tool transformed hours of daily manual labor into a process that takes only a few clicks. 

*Note: As this was built as an **internal utility tool** for controlled office environments, the UI is minimalist and advanced security/authentication layers are currently omitted to prioritize processing speed and operational efficiency.*

## 🌟 Key Features

- **Multi-Format OCR:** Supports JPG, PNG, WEBP, and PDF files.
- **Intelligent Extraction:** Uses `gemini-2.0-flash` to accurately identify Invoice Numbers, Dates, Vendors, and line items (excluding taxes and totals).
- **Redis Caching:** Implements Redis to cache AI extraction results, drastically reducing processing time and API costs for previously read files.
- **Automated Mapping:** Fuzzy-matches extracted product names with internal master data (`materials.json`) to ensure data consistency.
- **Excel Template Integration:** Writes data directly into a professional inventory-in Excel template with support for appending to existing files.
- **Responsive UI:** Modern web interface for file uploading, real-time preview of extracted data, and seamless export.

## 🚀 Tech Stack

- **Backend:** PHP 8.x
- **AI Engine:** Google Gemini API
- **Caching:** Redis
- **Spreadsheet Logic:** PhpSpreadsheet
- **Frontend:** Vanilla JS + CSS3

## 🛠 Installation & Setup

1. **Clone the repository:**
   ```bash
   git clone <your-repo-url>
   cd sheet
   ```

2. **Install dependencies:**
   ```bash
   composer install
   ```

3. **Configure the system:**
   Edit `config.php` and provide your Gemini API key:
   ```php
   define('GEMINI_API_KEY', 'your_actual_api_key_here');
   define('USE_REDIS', true); // Ensure Redis server is running
   ```

4. **Prepare Directories:**
   Ensure the `uploads/` folder is writable by the web server.

## 📂 File Structure

- `process.php`: The core AI engine handling OCR and data normalization.
- `export.php`: Manages the generation and modification of Excel files.
- `config.php`: Central configuration for API keys and paths.
- `sample/`: Contains the master Excel template (`sample.xlsx`).
- `uploads/`: Stores processed results and the material database (`materials.json`).

## 🛡 Security & Performance

- **Optimization:** PhpSpreadsheet is configured with `ReadFilter` and `setReadEmptyCells(false)` to minimize memory footprint during large file operations.
- **Formula Safety:** `setPreCalculateFormulas(false)` is used during export to prevent calculation-induced timeouts.
- **Sanitization:** Basic input sanitization is in place, though it is recommended to run this tool behind a VPN or internal network firewall.

---
*Built for accountants and warehouse managers to eliminate manual data entry.*
