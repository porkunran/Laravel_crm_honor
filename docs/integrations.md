# Integrations

How each lead source is connected, and what has still to be checked with real accounts.

Connections are set up by an admin under **Integrations**. Keys are stored encrypted with `APP_KEY` and are not shown again; only the website secret and the verify tokens, which the CRM makes itself, can be copied. The CRM must be reachable over HTTPS, and the cron line must run every minute.

## Not yet checked with real accounts

Everything below has automated tests with made-up data. **None of it has run against the real service yet.** Tick each line only after doing it on the live or staging address.

- [ ] **Ready-made form**: pasted into the real website, it shows in full on a phone, and an enquiry arrives as a lead within a minute
- [ ] **Turnstile** (if used): the check shows and passes on the real website
- [ ] **Website's own form** (only if you have one): the same, through the signed post
- [ ] **Mailbox**: the cPanel mailbox opens ("Test"), and an email forwarded by Gmail arrives with the portal, not Gmail, as its sender
- [ ] **99acres**: a real alert becomes a lead with the right name, mobile and project
- [ ] **Magicbricks**: the same
- [ ] **Housing.com**: the same
- [ ] **Meta**: the webhook is verified; "Send test" shows under Latest arrivals; a real advert lead arrives and its campaign appears under Reports › Marketing; an Instagram lead shows Instagram as its source
- [ ] **WhatsApp**: the webhook is verified; a message to the business number becomes a lead; a free reply, a template, a visit reminder and an executive alert arrive on a phone; "delivered" and "read" come back
- [ ] **Match messages**: "WhatsApp" and "Email" on a match reach a phone and a mailbox, with the brochure in the email
- [ ] **Report emails**: the daily report arrives at 08:30 and reads well in Gmail on a phone
- [ ] **Excel**: a real file of the team goes through import and undo on the server

The portal emails in `tests/Fixtures/emails` are **invented**, because no real samples were available. Expect to adjust the labels in `app/Integrations/Parsers` once real alerts arrive. Save each real alert there as an `.eml` file, with personal details changed. Until then an alert that cannot be read goes to the review queue; it is not lost.

## Ready-made website form

No web developer needed.

1. Integrations › Website forms › Connect › Save and test.
2. Under "Ready-made form for your website", type a name for the form and, for a project's own page, choose the project.
3. Copy the script line and paste it where the form should appear. In WordPress use a Custom HTML block. If the website builder does not allow scripts, use the iframe line.
4. Send yourself one enquiry and check that it arrives in Leads.

```html
<script src="https://crm.example.com/enquiry-form.js" data-form="Home page" data-project="Project name" async></script>
```

`data-theme="dark"` suits a dark page. `utm_campaign` in the page address is kept with the lead (script line only).

**If spam gets in:** create a free Turnstile widget at Cloudflare. As its hostname enter the **CRM's** address, not the website's, because the form is served from there. Then enter both keys under Website forms › Change.

A website with a strict Content-Security-Policy must allow the CRM's address in `script-src` and `frame-src`.

## Website's own form

Only for a website that has its own form and a developer. Copy the form address and the secret from Website forms.

The website's **server** sends each form as JSON to `POST /api/leads`. Never put the secret in the page itself.

| Header | Value |
| --- | --- |
| `Content-Type` | `application/json` |
| `X-Timestamp` | Unix time in seconds, at most 5 minutes off |
| `X-Signature` | `sha256=` + HMAC-SHA256 of `{timestamp}.{body}` with the secret, in hex |

| Field | Notes |
| --- | --- |
| `name`, `mobile` | Needed for a lead. Without them the enquiry waits in the review queue |
| `id` | Your own number for the submission. The same `id` twice counts once |
| `form` | Name of the form, shown with the lead |
| `project`, `bhk`, `budget`, `location`, `email`, `message` | `budget` can be `45 L - 60 L` |
| `whatsapp_consent` | `yes` only if they ticked a box that allows WhatsApp messages |
| `page`, `campaign` | Kept in the message |

```php
$body = json_encode(['id' => $submissionId, 'form' => 'Brochure form', 'name' => $name, 'mobile' => $mobile, 'project' => 'Project name']);
$time = (string) time();

$curl = curl_init('https://crm.example.com/api/leads');
curl_setopt_array($curl, [
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Timestamp: {$time}", 'X-Signature: sha256='.hash_hmac('sha256', "{$time}.{$body}", $secret)],
]);
$answer = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE); // 202 = received
```

Send it again later with the same `id` when the status is not 202. 401 means a wrong signature or clock, 422 a body that is not a JSON object, 429 too many requests (60 a minute), 503 switched off in the CRM.

## Portal emails

1. Create a mailbox used only for leads, such as `leads@` in cPanel. The CRM opens every unread email in it and marks it read.
2. In Gmail, add a filter for each portal's sender that forwards to this mailbox. Gmail asks to confirm the address once: the confirmation email lands in the mailbox, and in the CRM under Ignored.
3. Integrations › Portal email inbox: server, address, password, Save and test.

Emails from `99acres.com`, `magicbricks.com` and `housing.com` are read. If a portal uses another address, add it under Portal emails. If it names a project differently, add that name under Other names for our projects.

## Facebook and Instagram Lead Ads

1. In developers.facebook.com create a Business app with the Webhooks product. The page and the app must belong to the same verified business.
2. Create a long-lived page access token with `leads_retrieval`, `pages_manage_metadata`, `pages_show_list`, `pages_read_engagement` and `pages_manage_ads`. Real leads need these permissions at advanced access, which Meta reviews.
3. Integrations › Facebook and Instagram Lead Ads: page ID, token, app secret, Save and test. Copy the verify token and callback URL.
4. In the app, Webhooks › Page: enter both and subscribe to `leadgen`. Then press Test in the CRM again.
5. Under Facebook and Instagram forms, choose the project of each form and check what each answer fills.
6. In Business settings, give the app leads access to the page if Leads Access Manager is on.

## WhatsApp Business

1. In the Meta app add the WhatsApp product and register the business number. A number in the Cloud API may stop working in the normal WhatsApp app; check this with Meta before moving a number in use.
2. Create a permanent system user token with `whatsapp_business_messaging` and `whatsapp_business_management`.
3. Integrations › WhatsApp Business: both IDs, token, app secret, Save and test.
4. In the app, WhatsApp › Configuration: enter the callback URL and verify token, and subscribe to `messages`.
5. Create templates in WhatsApp Manager. After approval, refresh them in the CRM, choose what each is used for and what fills its blanks. Reminders and alerts each use one template; without one, email and in-app alerts still go out.

Meta charges for template messages. Executives need their own mobile or WhatsApp number on their person page to get alerts.

## When something stops

- The card turns red, admins get an alert, and Home shows it. Fix the cause, press Test, then open the waiting enquiries in the review queue and press Try again.
- `META_GRAPH_VERSION` in `.env` sets Meta's API version. Meta retires each version after about two years.
- Raw content is deleted after 180 days, that of ignored emails after 30 days. Anything waiting for review is kept until someone decides.
