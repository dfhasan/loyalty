# Wallet badges

The customer card page (`/c/{token}`) shows the official **Add to Apple Wallet** and
**Add to Google Wallet** badges when their artwork is in this folder. Without it, the page falls
back to a styled text button. Both companies require their own artwork, unmodified, so it isn't
committed here. Download it from the official brand pages:

| File | Source |
|------|--------|
| `apple-en.svg`, `apple-ar.svg` | Apple Wallet "Add to Apple Wallet" guidelines: <https://developer.apple.com/wallet/add-to-apple-wallet-guidelines/> (download the badge kit, then use the English and Arabic SVGs) |
| `google-en.svg`, `google-ar.svg` | Google Wallet brand guidelines: <https://developers.google.com/wallet/generic/resources/brand-guidelines> (download the "Add to Google Wallet" button assets, then use the English and Arabic SVGs) |

Rename the files exactly as shown. The page picks the visitor's language and falls back to the
English badge when the Arabic one is missing. Nothing needs rebuilding: the files are served as is.
