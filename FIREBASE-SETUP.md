# RuangKita — Firebase setup

## Status
GitHub Pages hosts the static website. Firestore and Firebase Authentication are separate Google services.
The current `index.html` is the local prototype. It is not yet connected to Firebase. Do not use it for real family financial data until Firebase integration is completed and tested.

## 1. Create Firebase project
1. Open https://console.firebase.google.com/
2. Create a project named `RuangKita`.
3. Add a Web App (</> icon) and copy its Firebase web configuration.
4. Enable Authentication > Sign-in method > Email/Password.
5. Create two accounts, one for Suami and one for Istri.
6. Create Firestore Database in production mode.

## 2. Add family membership
Use the two Firebase Authentication user UIDs (not email addresses) and create:
- `families/ruangkita-keluarga/members/{UID_SUAMI}` with fields `displayName: "Suami"`, `role: "husband"`
- `families/ruangkita-keluarga/members/{UID_ISTRI}` with fields `displayName: "Istri"`, `role: "wife"`

Only create membership documents for the two intended accounts. The Firestore rules deny client-side writes to membership records.

## 3. Deploy Firestore rules
Publish the contents of `firestore.rules` in Firebase Console > Firestore Database > Rules.
The rules let both members read family transactions, but only the transaction creator can update or delete their own transaction. Creator identity and creation timestamp are immutable.

## 4. Website configuration
Copy the web app config into `firebase-config.js` using `firebase-config.example.js` as a template. Firebase web config is designed to be public; never put service-account JSON or private server credentials in this repository.

## 5. GitHub Pages
In the GitHub repository, open Settings > Pages > Deploy from a branch > main > /(root) > Save.
The app URL will be https://febryansyaharbi-ctrl.github.io/Note-task/

## Important
The current prototype still uses browser localStorage and a simulated profile picker. Firebase Authentication, Firestore reads/writes, live synchronization, and the final rules must be integrated and tested before real use. Do not enter actual family financial information yet.
