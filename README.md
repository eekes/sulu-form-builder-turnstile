# Cloudflare Turnstile for the Sulu Form Builder

[Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/) as a spam check for forms built with the
[Sulu Form Builder](https://sulu.eekes.be/sulu-form-builder-bundle): a privacy-friendly alternative to a CAPTCHA.
Editors switch it on per form, most visitors never see a challenge, and blocked submissions land in the **Spam** tab
of the form, where a person caught by mistake can be released.

## What's inside

- [**How it decides**](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#how-it-decides): verified once when the visitor finishes, an expired token gives the step back, and never stuck when Cloudflare can't be reached.
- [**What the visitor sees**](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#what-the-visitor-sees): usually nothing; a checkbox in the language of the form when Cloudflare is unsure.
- [**Testing locally**](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#testing-locally): Cloudflare's test keys for every path, from always passing to always blocked.
- [**The Spam tab**](https://sulu.eekes.be/sulu-form-builder-bundle/spam-protection#the-spam-tab): every blocked submission with Cloudflare's reason.
- [**Privacy and Content Security Policy**](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#privacy-and-content-security-policy): what to add to your privacy policy and CSP.

## Documentation

[Installation](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#installation), [configuration](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile#configuration) and the other spam checks: **[sulu.eekes.be/sulu-form-builder-bundle/turnstile](https://sulu.eekes.be/sulu-form-builder-bundle/turnstile)**.

## License

MIT
