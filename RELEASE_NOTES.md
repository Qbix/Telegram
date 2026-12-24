# Telegram release notes

## Changes made for the Calendars app (December 2026)

These changes sit on top of upstream commit `914300c`.

### Added

- `Telegram/bot/apiUrl` (default `https://api.telegram.org`) names the Bot API server, in PHP (`Telegram_Bot::apiUrl()`, used by `endpoint()` and `getFileURL()`) and in node. An app can point it at a Bot API server of its own, and a test at a mock.

### Fixed

- A `/start intent-<token>` link works once. `Users_ExternalFrom_Telegram::authenticate` accepted the intent whether or not it was complete, so a second person who pressed a used link was attached to the account of the person it was made for. A completed intent is ignored now, and the person is handled as having sent a plain `/start`.
- `Telegram_Bot` in node did not work: it read `Q.Users.appInfo`, which is undefined in node (it is `Q.require("Users").appInfo`); it never exported the class (`module.exports`), so `Users_ExternalFrom_Telegram` could not call it; and it posted through `Q.Utils.post`, which puts the data in the query string where the Bot API expects the body. `api()` is a Promise and posts the body with `request`.
- The plugin's own `Streams/rules` entries (`deliver`, `invited` and `mentioned` with a `prepend`) are not where Streams reads them, which is `Streams/rules/deliver/{default,invited,mentioned}`, so they do nothing. They were left as they are. An app that wants Telegram tried first sets `{"prepend": ["telegram"]}` on those three, as the Calendars app does.
