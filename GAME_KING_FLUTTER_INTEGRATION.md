# Game King — Flutter Handover & Integration Brief

---

## 1. How the Game Ranking is Calculated

- **Target Users**: Top 4 winners filtered by the viewer's registered country.
- **Rounds Counted**: Distinct positive settled winning game rounds only (losses, refunds, and duplicate provider callbacks are excluded).
- **Ranking Priority**:
  1. `total_win_coins` (Highest total coins won in the week)
  2. `wins` (Total winning rounds count)
  3. `biggest_win` (Single biggest round payout)
  4. `user_id` (Tie breaker)
- **Period**: Weekly window runs from **Monday 00:00:00** to **Monday 00:00:00** (server database time). Supports `this_week` and `last_week`.

---

## 2. Web Page (WebView URL & Features)

- **Production URL**:
  ```text
  https://swanstarvoice.online/game_king.php?user_id={USER_ID_OR_VANITY}
  ```
- **Identifier Support**: `user_id` accepts either the user's permanent database ID (`1050`) OR vanity/public ID (`agha`). Parameters `uid` or `vanity` are also supported.
- **Navbar Included**:
  - Sticky top bar with purple circular Back Button.
  - Centered page title ("Game King").
  - Current Viewer Profile Chip: displays the signed-in user's profile picture (`userdp`), gold circular border, fallback initials circle, and display name.
  - Interactive "This week" / "Last week" tab toggle and real-time countdown timer to Monday 00:00.

---

## 3. Flutter WebView Integration & Close Button Handler

In your Flutter `InAppWebView`:

```dart
// 1. URL Construction
final gameKingUri = Uri.https(
  'swanstarvoice.online',
  '/game_king.php',
  <String, String>{'user_id': currentUser.uniqueUserId ?? currentUser.id.toString()},
);

// 2. InAppWebView Configuration & closeWebView Handler
InAppWebView(
  initialUrlRequest: URLRequest(url: WebUri.uri(gameKingUri)),
  initialSettings: InAppWebViewSettings(
    javaScriptEnabled: true,
    transparentBackground: false,
  ),
  onWebViewCreated: (controller) {
    // Tapping the navbar back button triggers this handler to pop the page
    controller.addJavaScriptHandler(
      handlerName: 'closeWebView',
      callback: (args) {
        Navigator.of(context).maybePop();
      },
    );

    // Optional: Return current user unique ID if page opens without query string
    controller.addJavaScriptHandler(
      handlerName: 'getUserId',
      callback: (args) {
        return currentUser.uniqueUserId ?? currentUser.id.toString();
      },
    );
  },
)
```

---

## 4. Direct JSON API (Optional)

If Flutter renders a custom native widget instead of WebView:

```http
GET https://swanstarvoice.online/game_weekly_winners.php?user_id={USER_ID_OR_VANITY}&period=this_week
Accept: application/json
```

**Response Summary**:
- `data.country`: User's country name
- `data.viewer`: Current user's profile (`user_name`, `profile_url`, `unique_user_id`)
- `data.winners`: Array of top 50 winners (`rank`, `user_name`, `profile_url`, `total_win_coins`, `wins`, `biggest_win`)

---

## 5. Admin Panel Banner Shortcut Button

- **Location**: Admin Panel -> Banners (Home Screen Banners, Home Slider, Room Launch Banners).
- **1-Click Button**: `+ Game King URL ({user_id})`
- **Inserted Value**:
  ```text
  https://swanstarvoice.online/game_king.php?user_id={user_id}
  ```
- **Automatic Replacement**: The backend banner service automatically replaces `{user_id}` with the authenticated user's ID or vanity when requested by the mobile app.

