# SOMALI NATIONAL BLOOD — Student Guide (Somali + English)

## Project-ku muxuu qabanayaa?
SOMALI NATIONAL BLOOD wuxuu isku xiraa Donors (dadka dhiigga ku deeqi kara) iyo Patients (dadka dhiigga raadinaya). Sidoo kale wuxuu leeyahay bangiyada dhiigga isbitaalada, xarunta su'aalaha iyo jawaabaha (Q&A), iyo maamulka dadka. Admin-ku wuxuu diiwaangelin karaa dad cusub, wuxuu arki karaa xogta buuxda ee dadka is-diiwaangeliyey, wuxuuna ka jawaabi karaa su'aal walba oo ay qabaan.

## Workflow / Sida uu u shaqeeyo
1. Donor ama Patient wuxuu iska diiwaangeliyaa `register.php`, ama Admin-ku wuxuu si toos ah uga diiwaangeliyaa `admin_users.php?tab=register`.
2. Patient wuxuu diraa request (`create_request.php`): blood group, city, hospital, units iyo date. Wuxuu sidoo kale joojin karaa ama dhammaystiri karaa codsigiisa (`request_action.php`).
3. Donor dashboard wuxuu tusaa requests leh group iyo city la mid ah profile-kiisa oo aanu weli ka jawaabin.
4. Donor wuxuu riixaa Accept ama Decline (`respond.php`), wuxuuna ka arkaa taariikhda jawaabihiisa `dashboard.php`.
5. Haddii uu Accept doorto, patient dashboard wuxuu tusayaa telefoonka donor-ka.
6. Qof walba (Donor, Patient, ama Booqde) wuxuu su'aal ka weydiin karaa `questions.php`.
7. Admin-ku wuxuu `admin_users.php` ka arkaa xogta buuxda ee qof walba (xogta shakhsi, codsiyada, jawaabaha deeq-bixinta, iyo su'aalaha), wuxuuna su'aal walba uga jawaabi karaa `questions.php` ama isla bogga xogta qofka.

## Database tables
- `users`: xogta Donor, Patient iyo Admin (oo ay ku jiraan gender, age, address, notes, registered_by).
- `blood_requests`: codsiyada dhiigga.
- `request_responses`: jawaabaha donors-ka.
- `hospitals` & `hospital_blood_stock`: isbitaalada iyo keydka dhiigga.
- `user_questions`: su'aalaha dadka iyo jawaabaha maamulka (`admin_reply`, `status`, `is_public`).

## Important
This is an academic prototype, not an emergency medical service. Never publish real donor details without informed consent. The website is not a clinical compatibility tool.
