=== TechieWorld Conflict Analyzer ===
Contributors: vikas1985
Tags: debugging, conflict, error log, developer tools, ai
Requires at least: 5.8
Tested up to: 7.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop guessing which plugin broke your site. Scan for hook/function conflicts and get an optional AI-powered, plain-English diagnosis.

== Description ==

Every WordPress developer knows the drill: something breaks, and you spend the next hour deactivating plugins one by one to find the culprit.

**TechieWorld Conflict Analyzer** speeds that up:

* **Static scan** — automatically detects when two active plugins register the same hook at the same priority, or declare the same top-level function name (a common cause of fatal "Cannot redeclare" errors).
* **Error log analysis** — reads your recent PHP error log and classifies severity (fatal / warning / deprecated).
* **AI diagnosis (optional)** — sends the gathered context (active plugins, detected overlaps, recent errors) to an AI provider you configure (Anthropic Claude or OpenAI), and returns a plain-English explanation of the likely root cause plus concrete next steps.
* **Scan history** — track past diagnoses and mark them resolved.

Every feature in this plugin is fully functional with no usage caps, license keys, or paywalls. The AI diagnosis step is optional: it only runs when you click "Analyze with AI" and you have entered your own provider API key. The static scan, error-log analysis, and scan history all work with no key at all.

You bring your own API key (Anthropic or OpenAI) — there is no plugin-side AI cost, and your key is only ever sent directly to the provider you choose.

= Privacy note =

When you click "Analyze with AI," this plugin sends the following to the AI provider you have configured: your active plugin names/versions, WordPress/PHP/theme version, any hook/function overlaps found by the static scan, and recent lines from your debug.log. No personal site content, user data, or database contents are included. Nothing is sent until you explicitly click "Analyze with AI" — the static scan step runs entirely locally.

== External services ==

This plugin can connect to a third-party AI provider to power the optional "Analyze with AI" feature. No external service is contacted by the static scan, the error-log reader, or scan history — those run entirely on your own server. An external request is made only when you have entered an API key in Settings and you click the "Analyze with AI" button. You choose which single provider is used (Anthropic or OpenAI) in Settings.

= Anthropic (Claude) API =

Used to generate the plain-English conflict diagnosis when "Anthropic" is selected as the provider.

* What is sent: your active plugin names and versions, your WordPress/PHP/theme versions, the hook/function overlaps detected by the local static scan, recent lines from your debug.log, and your Anthropic API key (as an authentication header).
* When it is sent: only when you click "Analyze with AI" with Anthropic selected as the provider.
* Endpoint: https://api.anthropic.com/v1/messages
* Terms of Service: https://www.anthropic.com/legal/commercial-terms
* Privacy Policy: https://www.anthropic.com/legal/privacy

= OpenAI API =

Used to generate the plain-English conflict diagnosis when "OpenAI" is selected as the provider.

* What is sent: your active plugin names and versions, your WordPress/PHP/theme versions, the hook/function overlaps detected by the local static scan, recent lines from your debug.log, and your OpenAI API key (as an authentication header).
* When it is sent: only when you click "Analyze with AI" with OpenAI selected as the provider.
* Endpoint: https://api.openai.com/v1/chat/completions
* Terms of Use: https://openai.com/policies/terms-of-use/
* Privacy Policy: https://openai.com/policies/privacy-policy/

== Installation ==

1. Upload the `vracd-conflict-analyzer` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. (Optional, for AI diagnosis) Go to **Conflict Analyzer → Settings** and add your Anthropic or OpenAI API key.
4. (Recommended) Add `define( 'WP_DEBUG_LOG', true );` to `wp-config.php` so PHP errors are captured for analysis.
5. Go to **Conflict Analyzer** and click **Run Scan**.

== Frequently Asked Questions ==

= Do I need an API key? =

Only for the optional "Analyze with AI" step. The static scan (hook/function overlap detection), error-log analysis, and scan history all work without any key.

= Is my data sent anywhere besides the AI provider I choose? =

No. Your API key and diagnostic context are sent directly to Anthropic or OpenAI's API (whichever you select) and nowhere else. See the "External services" section above for details.

= Will this slow down my site? =

No — the plugin only runs when you're actively using its admin dashboard. It adds no frontend overhead.

== Changelog ==

= 1.0.0 =
* Initial release: plugin/hook/function scanning, error log reader, optional AI diagnosis (Anthropic + OpenAI), scan history.
