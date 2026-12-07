# FitWell AI Insights Integration (overlay package)

This ZIP is an overlay update for the existing local FitWell XAMPP project. It adds a server-side OpenAI Responses API integration for AI Insights. It contains no API key and will not generate insights until you configure one.

## What changes
- Adds `api/user/generate_insights.php`
- Adds `config/ai.php` with a blank API key setting
- Updates `user/index.php`, `user/dashboard.js`, and `user/dashboard.css`
- Uses the existing MySQL `ai_insights` table. No SQL import is required.

## Install
1. Back up `C:\xampp\htdocs\fitwell` first.
2. Extract this ZIP and merge its files into `C:\xampp\htdocs\fitwell`, preserving the folder structure. Replace the included files when prompted.
3. Confirm that the existing `config/.htaccess` still contains `Require all denied`.
4. Open `C:\xampp\htdocs\fitwell\config\ai.php` in a code editor and put your API key between the quotes:
   `const FITWELL_AI_API_KEY = 'YOUR_API_KEY_HERE';`
   Keep the key on your computer. Do not paste it into this chat, place it in JavaScript, or share it in screenshots.
5. The default model is `gpt-6-luna`. If your API project does not have access to it, change `FITWELL_AI_MODEL` to a model enabled for your provider account.
6. Make sure Apache and MySQL are running. In the User Dashboard, open **AI insights**, read the data-sharing notice, tick the consent checkbox, and click **Generate AI insights**.

## Data sharing
The endpoint sends a limited JSON summary to OpenAI with direct account identifiers removed: fitness goal/activity preferences; recent workout entries; recent food names and macronutrients; aggregated water intake by day; and progress measurements. It does not send the user's name, email, user ID, uploaded documents, or free-text notes. Only the signed-in fitness user's own records are queried. The consent checkbox must be selected before the endpoint is called.

## Safeguards
- Requires a logged-in fitness user and CSRF token.
- API key remains server-side in `config/ai.php`.
- Limits generation to 3 requests per PHP session per hour.
- Saves insights to `ai_insights` with `review_status='not_required'` because these are general informational insights, not automatic plan changes.
- Disallows prediction and plateau-alert output unless there are at least 3 progress records spanning 14 or more days.
- Instructions prohibit diagnosis, treatment, dangerous recommendations, and guaranteed outcomes.
- Requires PHP cURL. If cURL is disabled, enable the `curl` extension in XAMPP PHP settings and restart Apache.
- API usage may incur charges. ChatGPT access and API usage/billing are separate. Check the API account's limits and billing before testing.
- Review your provider's privacy/data settings before sending real personal fitness records.

## Troubleshooting
- `AI is not configured yet`: add a valid API key to `config/ai.php`.
- Provider rejected the key: check the key and its project access.
- Usage/rate limit message: review usage limits and billing in your API account.
- `No suitable insights`: complete a fitness profile or add more records.

## Current limitations
This first version generates general recommendations and progress summaries from the user's current records. It does not train a custom machine-learning model on FitWell data. Predictions and plateau alerts are withheld until there is sufficient dated progress history, and still need careful evaluation before being used for decision-making.
