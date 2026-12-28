# RuangKita — Firebase setup

Firebase project configured in the website:
- Project ID: `ruangkita-11d03`
- Family document ID: `ruangkita-keluarga`

## Current app status
The root `index.html` now uses Firebase Authentication and Cloud Firestore SDK 13.5.1. Login uses Email/Password, and the app listens to Firestore changes in real time. The website is not ready for real use until the Firebase steps below are completed and tested.

## 1. Enable Authentication
1. Open https://console.firebase.google.com/project/ruangkita-11d03
2. Open Build > Authentication > Get started.
3. Open Sign-in method and enable Email/Password.
4. In Users, add two users manually: create two users with these usernames mapped to Firebase email addresses: `arbi` → `arbi@ruangkita.local`; `istri` → `istri@ruangkita.local`. Firebase Authentication requires passwords of at least 6 characters, so `1234` will be rejected. If you insist on a simple first-login password, use `123456` temporarily for both accounts, then change both immediately to strong unique passwords.
5. Copy each user's UID from the Users list. Do not share passwords in chat.

## 2. Create Firestore
1. Open Build > Firestore Database > Create database.
2. Choose Production mode and a region close to Indonesia (for example asia-southeast2 Jakarta, if offered).
3. Create the database.

## 3. Register the two family members
In Firestore Data, create this exact structure:
- Collection: `families`
  - Document: `ruangkita-keluarga`
    - Collection: `members`
      - Document ID: paste the Suami Authentication UID. Fields: `displayName` (string) = `Arbi`; `role` (string) = `husband`.
      - Document ID: paste the Istri Authentication UID. Fields: `displayName` (string) = `Istri`; `role` (string) = `wife`.

The login form accepts usernames `arbi` and `istri` (not email addresses), but Firebase Authentication accounts must be created using the mapped email addresses above. The document IDs must exactly match the Authentication UIDs. Do not use email addresses as document IDs.

## 4. Publish Firestore rules
1. Open Firestore Database > Rules.
2. Copy all contents from this repository's `firestore.rules`.
3. Paste them into the Rules editor and click Publish.

These rules let both family members read all family transactions, but only the creator can update or delete their own transaction. They also prevent client-side creation or modification of family membership documents. Each member may update only their own display-name profile.

## 5. Publish website with GitHub Pages
1. Open https://github.com/febryansyaharbi-ctrl/Note-task/settings/pages
2. Under Build and deployment choose `Deploy from a branch`.
3. Select branch `main` and folder `/(root)`, then Save.
4. Wait for GitHub Pages to finish deploying. Website URL: https://febryansyaharbi-ctrl.github.io/Note-task/

## Important security notes
- The Firebase Web API key in `index.html` is a public client identifier, not a password. Do not add service-account JSON or private server credentials to this repository.
- The app has no public self-registration form. Default display names are Arbi and Istri; each can later be changed from Pengaturan. The app maps usernames to the Firebase emails documented above. Create the two accounts in Firebase Console and add their membership documents as described above.
- Family membership documents are provisioned manually. Only the two intended UIDs should be members.
- Transactions store `ownerUid`; the Firestore rules enforce creator-only edit/delete even if someone bypasses the UI.
- Funds are shared family records; both members can update them. Transaction ownership restrictions do not apply to shared fund balances.
- Real-time synchronization is provided by Firestore listeners.
