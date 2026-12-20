# VediSMM for Drupal

Version 1.5.0. Create drafts from saved content. Ordinary saves send nothing. Select networks and publishing time in VediSMM.

## Connect

1. Extract `vedismm-1.5.0.tar.gz` into `modules/custom` under the Drupal 11 web root. Check for `modules/custom/vedismm/vedismm.info.yml` and enable the module under **Extend**.
2. Under **Configuration → Web services → VediSMM** (`/admin/config/services/vedismm`), save an [API token](https://vedismm.ru/app/api) with `posts:write` permission.
3. Grant editors **Create drafts in VediSMM** (`send content to vedismm`) and update access to the relevant nodes. For Russian, enable Interface Translation and add Russian. If needed, import `translations/vedismm.ru.po` at `/admin/config/regional/translate/import`.

The token is stored in Drupal State API, outside configuration export. Saving settings makes no API request. The first draft tests the token. Leave the token field blank to keep the saved token, enter a replacement or select **Remove saved token** and save. Revoke unused tokens in your workspace separately.

## Create your first draft

In **Content**, open the operations menu for a saved item and select **Create draft in VediSMM**. Check its title and choose **Create draft in VediSMM** to confirm.

The plugin sends the title, the `body` field as plain text, the content URL and link settings to `https://vedismm.ru/api/v1/posts`. Add media in your workspace. Readers need access to the linked page.

After confirmation, choose **Open draft**. If confirmation is missing, check your drafts before retrying. Ask the administrator to check the token and `posts:write` permission if access is denied.

## Links and UTM tags

Both options default to off. Enable **Shorten links** on the draft form for separate links per network. This enables **Add network source**. An empty or missing `utm_source` receives the network name while `utm_term` is preserved. If `utm_source` is already set, VediSMM keeps it and replaces any existing `utm_term` values with one network name.

[Accounts](https://vedismm.ru/app/accounts) · [Calendar](https://vedismm.ru/app/calendar) · [Import CSV](https://vedismm.ru/app/calendar/import)

## VK “Message community” button

Opt in when creating a draft. Choose a VK ID community with messages enabled and add 1–10 photos to the draft in VediSMM. The button opens the chat of the publishing community. The top-level `vk_message_button` flag is off by default and independent of link tracking. Check the VK preview before publishing.

## Audience

Choose “View audience report” in the VediSMM panel and sign in to your [workspace](https://vedismm.ru/app/audience). Review followers or members by network and account, 1/7/30-day changes, history and Excel export. Opening the link requires no token changes.

For server integrations, use `getAudienceReport` with `days` (7, 30 or 90), optional `accountId` and `page` (starting at 1). `GET /api/v1/analytics/audience-report` requires `analytics:read`. Keep the token on the server and restrict report access to the workspace owner. Request the next page when `has_more` is true. `null` means a measurement is unavailable.
