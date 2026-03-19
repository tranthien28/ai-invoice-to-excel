<?php
/**
 * SYSTEM CONFIGURATION - Sheet Project
 * Configure your API keys, file paths, and Redis settings here.
 */

// Gemini AI API Key - Get yours at https://aistudio.google.com/
define('GEMINI_API_KEY', 'YOUR_GEMINI_API_KEY_HERE');

// Path to the master Excel template used for exporting data
define('TEMPLATE_FILE', __DIR__ . '/sample/sample.xlsx');

// Directory where processed and exported files are stored
define('UPLOAD_DIR', __DIR__ . '/uploads/');

// The specific Gemini model version to use for OCR and data extraction
define('GEMINI_MODEL', 'gemini-2.0-flash');

/**
 * REDIS CONFIGURATION
 * Used for caching AI extraction results to optimize speed and reduce API costs.
 * Set USE_REDIS to false if you don't have a Redis server installed.
 */
define('USE_REDIS', true); 
define('REDIS_HOST', '127.0.0.1');
define('REDIS_PORT', 6379);
define('REDIS_AUTH', ''); // Leave empty if no password is required
