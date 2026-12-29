# Game King — Flutter Developer Instructions & Handover

---

## 1. How the Game Ranking is Calculated

- **Target Audience**: Shows the **Top 4 winners** from the viewer's registered country.
- **Rounds Counted**: Distinct positive settled winning game rounds only.
  - Losses, refunds, and duplicate provider callbacks are excluded.
- **Ranking Priority Rules**:
  1. `total_win_coins`: Highest total coins won during the week.
  2. `wins`: Total count of winning rounds.
  3. `biggest_win`: Highest single-round coin payout.
  4. `user_id`: Numeric database ID tie-breaker.
- **Weekly Cycle**:
  - Resets every **Monday at 00:00:00** and runs until next **Monday 00:00:00** (server database time).
  - Supports both `this_week` (current active week) and `last_week` (previous finalized week).

---

## 2. Web Page (WebView URL & Features)

- **Production URL**:
  ```text
  https://swanstarvoice.online/game_king.php?user_id={USER_ID_OR_VANITY}
  ```
- **Identifier Support**:
  - Accepts both internal numeric `users.id` (e.g. `1050`) and public vanity/custom IDs (e.g. `agha`).
  - Supports query parameters: `user_id`, `uid`, `userId`, `vanity`, or `unique_user_id`.
- **Top Navigation Bar Features**:
  - **Sticky Top Bar**: Anchored to the top with a smooth dark teal gradient matching the Game King design.
  - **Back Button**: Circular purple back icon (`/assets/recharge/button_back_to_top_circular_purple_back_icon_10fce9b3.png`).
  - **Centered Title**: "Game King".
  - **Viewer Profile Chip**: Displays the current user's profile picture (`userdp`), gold circular border, radial-gradient fallback initials circle, and user name.
  - **Real-Time Countdown**: Live countdown timer counting down to next Monday 00:00:00.
  - **Period Tabs**: Toggle between "This week" and "Last week" without page reload.

---

## 3. Flutter WebView Integration & Close Button Handler

In your Flutter `InAppWebView` implementation:

```dart
// 1. Build the target URL (pass vanity uniqueUserId or numeric id)
final gameKingUri = Uri.https(
  'swanstarvoice.online',
  '/game_king.php',
  <String, String>{
    'user_id': currentUser.uniqueUserId ?? currentUser.id.toString(),
  },
);

// 2. Configure InAppWebView & register closeWebView handler
InAppWebView(
  initialUrlRequest: URLRequest(url: WebUri.uri(gameKingUri)),
  initialSettings: InAppWebViewSettings(
    javaScriptEnabled: true,
    transparentBackground: false,
  ),
  onWebViewCreated: (controller) {
    // Handler triggered when the user taps the top navbar back button
    controller.addJavaScriptHandler(
      handlerName: 'closeWebView',
      callback: (args) {
        Navigator.of(context).maybePop();
      },
    );

    // Optional handler: returns user ID if web view is opened without URL params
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

If you need raw data for a native Flutter widget instead of the WebView:

```http
GET https://swanstarvoice.online/game_weekly_winners.php?user_id={USER_ID_OR_VANITY}&period=this_week
Accept: application/json
```

### Response Schema:
```json
{
  "status": "success",
  "message": "Weekly game winners fetched",
  "data": {
    "viewer_user_id": 1050,
    "viewer": {
      "user_id": 1050,
      "unique_user_id": "agha",
      "user_name": "Agha Jan",
      "profile_url": "https://swanstarvoice.online/uploads/profile/1050.jpg"
    },
    "country": "Pakistan",
    "country_code": "PK",
    "period": "this_week",
    "period_label": "This week winners",
    "starts_at": "2026-10-19 00:00:00",
    "ends_at": "2026-10-26 00:00:00",
    "total": 50,
    "winners": [
      {
        "rank": 1,
        "user_id": 1050,
        "user_name": "Agha Jan",
        "profile_url": "https://swanstarvoice.online/uploads/profile/1050.jpg",
        "wins": 42,
        "total_win_coins": 58000000,
        "biggest_win": 12500000,
        "last_win_at": "2026-10-21 15:30:00"
      }
    ]
  }
}
```

---

## 5. Admin Panel Banner Shortcut Button

- **Location**: Admin Panel -> Banners (Home Screen Banners, Home Slider, Room Launch Banners).
- **1-Click Shortcut Button**: `+ Game King URL ({user_id})`
- **Stored Template Value**:
  ```text
  https://swanstarvoice.online/game_king.php?user_id={user_id}
  ```
- **Automatic Replacement**: When the app requests banner endpoints (`get_home_banners.php`, `get_user_banners.php`, or `get_rooms_launch_banners.php`), the backend automatically replaces `{user_id}` with the authenticated user's ID or vanity ID before delivering the URL to the app.
