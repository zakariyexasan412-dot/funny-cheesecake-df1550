// Firebase Auth + Cloud Firestore Adapter for Somali National Blood Donation System
// Loaded dynamically by index.html when Firebase Hosting (/__/firebase/init.json) or SNBDS_FIREBASE_CONFIG is active.

import { initializeApp, deleteApp } from 'https://www.gstatic.com/firebasejs/11.6.0/firebase-app.js';
import {
  getAuth,
  onAuthStateChanged,
  signInAnonymously,
  signInWithEmailAndPassword,
  createUserWithEmailAndPassword,
  signOut,
  sendPasswordResetEmail,
  updatePassword,
  verifyBeforeUpdateEmail
} from 'https://www.gstatic.com/firebasejs/11.6.0/firebase-auth.js';
import {
  getFirestore,
  collection,
  doc,
  query,
  where,
  getDoc,
  getDocs,
  setDoc,
  updateDoc,
  deleteDoc,
  onSnapshot,
  runTransaction,
  serverTimestamp
} from 'https://www.gstatic.com/firebasejs/11.6.0/firebase-firestore.js';

let fbApp = null;
let fbAuth = null;
let fbDb = null;
let fbConfigResolved = null;
let fbProjectId = '';
let fbNeedsBootstrap = false;
let suppressAnonAutoSignIn = false;
let realtimeUnsubs = [];
let activeRealtimeKey = null;
let realtimeRefreshTimer = null;
let realtimeCb = null;

function cleanUsernameKey(u) {
  return String(u || '').trim().toLowerCase().replace(/[^a-z0-9._@-]/g, '');
}

async function resolveFirebaseConfig() {
  const manual = window.SNBDS_FIREBASE_CONFIG;
  if (manual && manual.apiKey && manual.projectId) {
    return manual;
  }
  if (location.protocol === 'http:' || location.protocol === 'https:') {
    try {
      const r = await fetch('/__/firebase/init.json', { cache: 'no-store' });
      if (r.ok) {
        const cfg = await r.json();
        if (cfg && cfg.apiKey && cfg.projectId) {
          return cfg;
        }
      }
    } catch (_) {}
  }
  return null;
}

async function safeGetQuery(qRef) {
  try {
    const snap = await getDocs(qRef);
    return snap.docs.map(d => ({ _docId: d.id, ...d.data() }));
  } catch (_) {
    return [];
  }
}

function mergeDocsById(...lists) {
  const map = new Map();
  for (const list of lists) {
    for (const item of list) {
      map.set(item._docId || String(item.id), item);
    }
  }
  return Array.from(map.values());
}

async function ensureAuthSession() {
  if (!fbAuth.currentUser) {
    try {
      await signInAnonymously(fbAuth);
    } catch (err) {
      console.warn('Anonymous Firebase Auth unavailable:', err && err.code ? err.code : err);
      return null;
    }
  }
  return fbAuth.currentUser;
}

function clearRealtimeListeners() {
  while (realtimeUnsubs.length) {
    const unsub = realtimeUnsubs.pop();
    try {
      if (typeof unsub === 'function') unsub();
    } catch (_) {}
  }
  activeRealtimeKey = null;
}

function scheduleRealtimeSync() {
  if (!realtimeCb || suppressAnonAutoSignIn) return;
  if (realtimeRefreshTimer) clearTimeout(realtimeRefreshTimer);
  realtimeRefreshTimer = setTimeout(async () => {
    try {
      const refreshed = await fetchFullFirebaseState();
      if (realtimeCb) realtimeCb(refreshed);
    } catch (_) {}
  }, 450);
}

function attachRealtimeListeners(stateObj) {
  if (!fbDb || !fbAuth || !realtimeCb) return;
  const authUser = fbAuth.currentUser;
  const uid = authUser ? authUser.uid : 'guest';
  const cur = (stateObj && stateObj.currentUserId && Array.isArray(stateObj.people))
    ? stateObj.people.find(p => p.id === stateObj.currentUserId)
    : null;
  const role = cur ? String(cur.role || '') : (authUser && !authUser.isAnonymous ? 'user' : 'anon');
  const listenerKey = uid + '|' + role;
  if (activeRealtimeKey === listenerKey && realtimeUnsubs.length > 0) return;

  clearRealtimeListeners();
  activeRealtimeKey = listenerKey;

  const isStaffPlus = ['staff', 'admin', 'owner'].includes(role);
  const targets = [
    collection(fbDb, 'hospitals'),
    collection(fbDb, 'questions'),
    doc(fbDb, 'site_settings', 'public'),
    doc(fbDb, 'site_settings', 'bootstrap'),
    isStaffPlus ? collection(fbDb, 'donor_offers') : query(collection(fbDb, 'donor_offers'), where('is_active', '==', true)),
    isStaffPlus ? collection(fbDb, 'staff_broadcasts') : query(collection(fbDb, 'staff_broadcasts'), where('is_active', '==', true)),
    isStaffPlus ? collection(fbDb, 'blood_requests') : query(collection(fbDb, 'blood_requests'), where('is_private', '==', false)),
    isStaffPlus ? collection(fbDb, 'hospital_patient_requests') : query(collection(fbDb, 'hospital_patient_requests'), where('status', 'in', ['confirmed', 'partial', 'fulfilled']))
  ];
  if (isStaffPlus) {
    targets.push(collection(fbDb, 'users'));
    targets.push(collection(fbDb, 'hospital_donations'));
  }

  for (const ref of targets) {
    let initialSkipped = false;
    const unsub = onSnapshot(
      ref,
      () => {
        if (!initialSkipped) {
          initialSkipped = true;
          return;
        }
        scheduleRealtimeSync();
      },
      () => {}
    );
    realtimeUnsubs.push(unsub);
  }
}

async function fetchFullFirebaseState() {
  const authUser = await ensureAuthSession();
  const isRealUser = Boolean(authUser && !authUser.isAnonymous);

  let myProfile = null;
  if (isRealUser) {
    try {
      const mySnap = await getDoc(doc(fbDb, 'users', authUser.uid));
      if (mySnap.exists()) {
        myProfile = { _docId: mySnap.id, ...mySnap.data() };
      }
    } catch (_) {}
  }

  const myRole = myProfile ? String(myProfile.role || '') : '';
  const isStaffPlus = ['staff', 'admin', 'owner'].includes(myRole);
  const isHospitalUser = myRole === 'hospital';

  let bootSnap = null;
  let pubSnap = null;
  try {
    bootSnap = await getDoc(doc(fbDb, 'site_settings', 'bootstrap'));
  } catch (_) {}
  try {
    pubSnap = await getDoc(doc(fbDb, 'site_settings', 'public'));
  } catch (_) {}

  fbNeedsBootstrap = !(bootSnap && bootSnap.exists());

  const hospitalsPromise = safeGetQuery(collection(fbDb, 'hospitals'));
  const questionsPromise = safeGetQuery(collection(fbDb, 'questions'));

  const peoplePromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'users'))
    : Promise.resolve(myProfile ? [myProfile] : []);

  const donorOffersPromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'donor_offers'))
    : (isRealUser
        ? Promise.all([
            safeGetQuery(query(collection(fbDb, 'donor_offers'), where('is_active', '==', true))),
            safeGetQuery(query(collection(fbDb, 'donor_offers'), where('donorUid', '==', authUser.uid)))
          ]).then(([a, b]) => mergeDocsById(a, b))
        : safeGetQuery(query(collection(fbDb, 'donor_offers'), where('is_active', '==', true))));

  const broadcastsPromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'staff_broadcasts'))
    : safeGetQuery(query(collection(fbDb, 'staff_broadcasts'), where('is_active', '==', true)));

  const requestsPromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'blood_requests'))
    : (isRealUser
        ? Promise.all([
            safeGetQuery(query(collection(fbDb, 'blood_requests'), where('is_private', '==', false))),
            safeGetQuery(query(collection(fbDb, 'blood_requests'), where('patientUid', '==', authUser.uid))),
            isHospitalUser
              ? safeGetQuery(query(collection(fbDb, 'blood_requests'), where('hospitalOwnerUid', '==', authUser.uid)))
              : Promise.resolve([])
          ]).then(([a, b, c]) => mergeDocsById(a, b, c))
        : safeGetQuery(query(collection(fbDb, 'blood_requests'), where('is_private', '==', false))));

  const donationsPromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'hospital_donations'))
    : (isRealUser
        ? Promise.all([
            safeGetQuery(query(collection(fbDb, 'hospital_donations'), where('donorUid', '==', authUser.uid))),
            isHospitalUser
              ? safeGetQuery(query(collection(fbDb, 'hospital_donations'), where('hospitalOwnerUid', '==', authUser.uid)))
              : Promise.resolve([])
          ]).then(([a, b]) => mergeDocsById(a, b))
        : Promise.resolve([]));

  const ordersPromise = isStaffPlus
    ? safeGetQuery(collection(fbDb, 'hospital_patient_requests'))
    : (isRealUser
        ? Promise.all([
            safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('status', 'in', ['confirmed', 'partial', 'fulfilled']))),
            safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('is_private', '==', false))),
            safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('patientUid', '==', authUser.uid))),
            isHospitalUser
              ? safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('hospitalOwnerUid', '==', authUser.uid)))
              : Promise.resolve([])
          ]).then(([a, b, c, d]) => mergeDocsById(a, b, c, d))
        : Promise.all([
            safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('status', 'in', ['confirmed', 'partial', 'fulfilled']))),
            safeGetQuery(query(collection(fbDb, 'hospital_patient_requests'), where('is_private', '==', false)))
          ]).then(([a, b]) => mergeDocsById(a, b)));

  const [hospitals, people, requests, donorOffers, staffBroadcasts, hospitalDonations, hospitalPatientOrders, questions] = await Promise.all([
    hospitalsPromise,
    peoplePromise,
    requestsPromise,
    donorOffersPromise,
    broadcastsPromise,
    donationsPromise,
    ordersPromise,
    questionsPromise
  ]);

  const sortByIdDesc = (arr) => arr.sort((a, b) => (Number(b.id) || 0) - (Number(a.id) || 0));
  sortByIdDesc(hospitals);
  sortByIdDesc(people);
  sortByIdDesc(requests);
  sortByIdDesc(donorOffers);
  sortByIdDesc(staffBroadcasts);
  sortByIdDesc(hospitalDonations);
  sortByIdDesc(hospitalPatientOrders);
  sortByIdDesc(questions);

  return {
    dbConnected: true,
    dbEngine: 'firebase',
    dbName: fbProjectId || 'Firebase Firestore',
    needsBootstrap: fbNeedsBootstrap,
    currentUserId: myProfile ? myProfile.id : null,
    heroPhotoUrl: (pubSnap && pubSnap.exists() && pubSnap.data().heroPhotoUrl) ? String(pubSnap.data().heroPhotoUrl) : '',
    hospitals,
    people,
    requests,
    donorOffers,
    staffBroadcasts,
    hospitalDonations,
    hospitalPatientOrders,
    questions
  };
}

function nextNumericId(list) {
  const maxExisting = (list || []).reduce((m, x) => Math.max(m, Number(x.id) || 0), 0);
  return Math.max(Date.now(), maxExisting + 1);
}

async function resolveIdentifierToEmail(ident) {
  const clean = String(ident || '').trim().toLowerCase();
  if (!clean) return '';
  if (clean.includes('@')) return clean;
  await ensureAuthSession();
  try {
    const snap = await getDoc(doc(fbDb, 'usernames', cleanUsernameKey(clean)));
    if (snap.exists() && snap.data().email) {
      return String(snap.data().email).trim().toLowerCase();
    }
  } catch (_) {}
  return clean;
}

function compressHeroDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onerror = () => reject(new Error('Failed to read image file'));
    reader.onload = ev => {
      const img = new Image();
      img.onerror = () => resolve(String(ev.target.result || ''));
      img.onload = () => {
        const maxW = 960;
        const scale = img.width > maxW ? (maxW / img.width) : 1;
        const w = Math.max(1, Math.round(img.width * scale));
        const h = Math.max(1, Math.round(img.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0, w, h);
        resolve(canvas.toDataURL('image/jpeg', 0.75));
      };
      img.src = String(ev.target.result || '');
    };
    reader.readAsDataURL(file);
  });
}

function buildStarterSeed(ownerUid) {
  const today = new Date().toISOString().slice(0, 10);
  const hospitals = [
    {
      id: 1,
      name: 'Digfeer Hospital',
      city: 'Mogadishu',
      district: 'Hodan',
      address: 'Hodan District, Mogadishu',
      phone: '+252 61 0000001',
      email: 'digfeer@hospital.so',
      image_url: '',
      working_hours: '24/7 Emergency Blood Bank · Walk-in 07:30 AM - 09:00 PM',
      yearly_served_stats: '2024: 1,840 patients · 2025: 2,190 patients · 2026: 740+ patients',
      issuing_methods: ['Direct Blood Bank Pickup', '24/7 Emergency Issuance', 'Hospital-to-Hospital Transfer'],
      issuing_notes: 'Open 24/7. Laboratory crossmatching required before blood issuance.',
      stock: { 'O+': 14, 'A+': 9, 'B+': 6, 'AB+': 3 },
      needs: { 'O-': { units: 8, urgency: 'emergency', notes: 'Maternity & Trauma Ward' }, 'A-': { units: 5, urgency: 'urgent', notes: 'Surgical unit' } },
      ownerUid
    },
    {
      id: 2,
      name: 'Banadir Hospital',
      city: 'Mogadishu',
      district: 'Wadajir',
      address: 'Wadajir District, Mogadishu',
      phone: '+252 61 0000002',
      email: 'banadir@hospital.so',
      image_url: '',
      working_hours: 'Sat-Thu 07:00 AM - 10:00 PM · 24/7 Maternity Emergency',
      yearly_served_stats: '2024: 1,520 patients · 2025: 1,780 patients · 2026: 610+ patients',
      issuing_methods: ['Direct Blood Bank Pickup', 'Family Replacement Program', 'Doctor Prescription Required'],
      issuing_notes: 'Bring patient slip from attending physician.',
      stock: { 'O+': 11, 'B+': 7, 'A-': 4, 'O-': 2 },
      needs: { 'AB-': { units: 4, urgency: 'urgent', notes: 'NICU emergency' }, 'O-': { units: 6, urgency: 'emergency', notes: 'Urgent reserve' } },
      ownerUid
    },
    {
      id: 3,
      name: 'Martiini Hospital',
      city: 'Mogadishu',
      district: 'Hamar Weyne',
      address: 'Hamar Weyne District, Mogadishu',
      phone: '+252 61 0000003',
      email: 'martiini@hospital.so',
      image_url: '',
      working_hours: 'Sun-Thu 08:00 AM - 08:00 PM · Emergency On-Call',
      yearly_served_stats: '2024: 980 patients · 2025: 1,210 patients · 2026: 480+ patients',
      issuing_methods: ['Direct Blood Bank Pickup', 'Scheduled Ward Delivery'],
      issuing_notes: 'Daytime & emergency blood bank desk available.',
      stock: { 'A+': 8, 'O+': 6, 'B+': 3 },
      needs: { 'B+': { units: 5, urgency: 'routine', notes: 'Weekly stock' } },
      ownerUid
    }
  ];

  const broadcasts = [
    {
      id: 1,
      hospital_id: 1,
      broadcast_type: 'hospital_need',
      blood_group: 'O-',
      title: 'Digfeer Hospital Urgently Needs O- Blood',
      message: '8 units of O- blood are needed immediately for the Maternity & Trauma Ward.',
      location: 'Hodan, Mogadishu · Digfeer Hospital',
      reason: 'Maternity & Trauma Ward emergency',
      is_active: true,
      created_at: today
    },
    {
      id: 2,
      hospital_id: 1,
      broadcast_type: 'hospital_stock',
      blood_group: 'O+',
      title: 'Digfeer Hospital Has O+ & A+ Blood Available',
      message: '14 units of O+ and 9 units of A+ are ready for patients upon doctor prescription.',
      location: 'Hodan, Mogadishu · Digfeer Blood Bank',
      reason: 'Available for patient issuance',
      is_active: true,
      created_at: today
    }
  ];

  const donorOffers = [
    {
      id: 1,
      donor_user_id: null,
      donorUid: null,
      donor_name: 'Axmed Maxamed Cabdi',
      donor_phone: '+252 61 5551101',
      donor_email: 'axmed@example.so',
      blood_group: 'O+',
      city: 'Mogadishu',
      district: 'Hodan District',
      age: '27',
      gender: 'Male',
      address: 'Hodan District',
      notes: 'Available anytime for O+ emergency blood donation.',
      is_active: true,
      created_at: today
    }
  ];

  const questions = [
    {
      id: 1,
      name: 'Fartuun Xasan Cali',
      phone: '+252 61 5552202',
      email: 'fartuun@example.so',
      subject: 'How often can I donate blood?',
      question: 'I donated blood two months ago. When can I donate again?',
      reply: 'Healthy donors typically wait 8 to 12 weeks (56–90 days) between whole blood donations, confirmed by hospital medical staff.',
      status: 'answered',
      created_at: today
    },
    {
      id: 2,
      name: 'Cabdiraxmaan Nuur',
      phone: '+252 61 5553303',
      email: 'abdirahman@example.so',
      subject: 'O+ blood availability',
      question: 'How quickly will I see a donor contact after submitting a request?',
      reply: '',
      status: 'pending',
      created_at: today
    }
  ];

  return { hospitals, broadcasts, donorOffers, questions };
}

function friendlyFirebaseError(err, isSo) {
  const code = err && err.code ? String(err.code) : '';
  if (code === 'auth/email-already-in-use') {
    return isSo ? 'Gmail/Email-kan horay ayaa loo diiwaangeliyey.' : 'This Gmail/Email is already registered.';
  }
  if (code === 'auth/invalid-credential' || code === 'auth/wrong-password' || code === 'auth/user-not-found') {
    return isSo ? 'Gmail/Username ama erayga sirta ahi waa khalad.' : 'Gmail/Username or password is incorrect.';
  }
  if (code === 'auth/weak-password') {
    return isSo ? 'Password-ku waa inuu ahaadaa ugu yaraan 8 xaraf.' : 'Password must be at least 8 characters.';
  }
  if (code === 'auth/requires-recent-login') {
    return isSo ? 'Ammaan dartiis dib u soo gal akoonkaaga ka hor intaadan beddelin email/password.' : 'Please sign out and sign back in before changing email/password.';
  }
  if (code === 'permission-denied') {
    return isSo ? 'Ma lihid ogolaansho aad wax ku beddesho (Firestore Rules).' : 'Permission denied by Firestore security rules.';
  }
  return (err && err.message) ? err.message : 'Firebase error occurred.';
}

async function handleAction(action, payload, formData, currentState, lang) {
  const isSo = lang === 'so';
  const input = { ...(payload || {}) };
  if (formData instanceof FormData) {
    for (const [k, v] of formData.entries()) {
      if (!(v instanceof File)) input[k] = v;
    }
  }

  const refresh = async (msg, ok = true) => {
    const nextState = await fetchFullFirebaseState();
    attachRealtimeListeners(nextState);
    return { ok, msg, state: nextState };
  };

  await ensureAuthSession();
  const meUser = (fbAuth.currentUser && !fbAuth.currentUser.isAnonymous)
    ? (currentState.people || []).find(p => p.uid === fbAuth.currentUser.uid || p.id === currentState.currentUserId)
    : null;

  try {
    switch (action) {
      case 'bootstrap_owner': {
        const email = String(input.email || '').trim().toLowerCase();
        const username = cleanUsernameKey(input.username || 'owner') || 'owner';
        const pw = String(input.password || '');
        const seedDemo = Boolean(input.seed_demo !== false);
        if (!email.includes('@') || pw.length < 8) {
          return { ok: false, msg: isSo ? 'Geli Gmail sax ah iyo password 8+ xaraf ah.' : 'Enter a valid Gmail and password (8+ chars).' };
        }
        suppressAnonAutoSignIn = true;
        const cred = await createUserWithEmailAndPassword(fbAuth, email, pw);
        const uid = cred.user.uid;
        suppressAnonAutoSignIn = false;

        await setDoc(doc(fbDb, 'site_settings', 'bootstrap'), {
          ownerUid: uid,
          initializedAt: serverTimestamp()
        });
        await setDoc(doc(fbDb, 'users', uid), {
          id: 100,
          uid,
          username,
          name: 'System Owner & CEO',
          email,
          phone: '+252 61 0000000',
          city: 'Mogadishu',
          role: 'owner',
          blood_group: '',
          available: true,
          age: '',
          gender: '',
          address: 'Executive Office',
          hospital_id: null,
          source: 'System Owner / CEO',
          created_at: new Date().toISOString().slice(0, 10)
        });
        await setDoc(doc(fbDb, 'usernames', username), { email, role: 'owner', uid });
        await setDoc(doc(fbDb, 'site_settings', 'public'), { heroPhotoUrl: '', updatedAt: serverTimestamp() });

        if (seedDemo) {
          const seed = buildStarterSeed(uid);
          for (const h of seed.hospitals) {
            await setDoc(doc(fbDb, 'hospitals', 'h_' + h.id), h);
          }
          for (const b of seed.broadcasts) {
            await setDoc(doc(fbDb, 'staff_broadcasts', 'b_' + b.id), b);
          }
          for (const o of seed.donorOffers) {
            await setDoc(doc(fbDb, 'donor_offers', 'o_' + o.id), o);
          }
          for (const q of seed.questions) {
            await setDoc(doc(fbDb, 'questions', 'q_' + q.id), q);
          }
        }
        return await refresh(isSo ? 'Akoonka Owner-ka iyo Firebase Database waa la diyaariyey!' : 'Owner account created and Cloud Firestore initialized!');
      }

      case 'login': {
        const email = await resolveIdentifierToEmail(input.identifier);
        const pw = String(input.password || '');
        if (!email.includes('@')) {
          return { ok: false, msg: isSo ? 'Username-kan lama helin. Fadlan geli Gmail-kaaga.' : 'Username not found. Please sign in with your Email.' };
        }
        suppressAnonAutoSignIn = true;
        await signInWithEmailAndPassword(fbAuth, email, pw);
        suppressAnonAutoSignIn = false;
        const st = await fetchFullFirebaseState();
        const found = st.people.find(p => p.uid === fbAuth.currentUser.uid);
        return {
          ok: true,
          msg: (isSo ? 'Ku soo dhawoow, ' : 'Welcome back, ') + (found ? found.name : email) + '!',
          state: st
        };
      }

      case 'logout': {
        await signOut(fbAuth);
        return await refresh(isSo ? 'Waad ka baxday akoonka.' : 'You have logged out.');
      }

      case 'forgot_password': {
        const email = await resolveIdentifierToEmail(input.identifier);
        if (!email.includes('@')) {
          return { ok: false, msg: isSo ? 'Geli Gmail-kaaga saxda ah.' : 'Please enter a valid Gmail/Email address.' };
        }
        await sendPasswordResetEmail(fbAuth, email);
        return {
          ok: true,
          msg: isSo
            ? `Link-ga beddelidda password-ka waxaa loo diray ${email}! Ka hubi Gmail-ka mobile-kaaga (Inbox & Spam).`
            : `Password reset email sent to ${email}! Check your Gmail Inbox and Spam on your phone.`
        };
      }

      case 'register_person':
      case 'portal_register_person': {
        const name = String(input.name || '').trim();
        const email = String(input.email || '').trim().toLowerCase();
        const pw = String(input.password || '12345678');
        const rawUname = cleanUsernameKey(input.username || '');
        const phone = String(input.phone || '').trim();
        const city = String(input.city || 'Mogadishu').trim();
        const role = String(input.role || 'donor');
        const bg = String(input.blood_group || '');
        if (!name || !email.includes('@') || !phone || pw.length < 8 || (role === 'donor' && !bg)) {
          return { ok: false, msg: isSo ? 'Buuxi dhammaan meelaha muhiimka ah, nooca dhiigga, iyo password 8+ xaraf.' : 'Complete all required fields, blood group for donors, and password (8+ chars).' };
        }
        const safeRole = ['donor', 'patient'].includes(role) ? role : 'patient';
        const nid = nextNumericId(currentState.people);
        const uname = rawUname || cleanUsernameKey(email.split('@')[0] + nid);
        const isAvail = input.available !== undefined ? Boolean(input.available) : true;

        const isProvisioningByAdmin = action === 'portal_register_person' &&
          meUser && ['owner', 'admin'].includes(meUser.role) && fbConfigResolved;

        let uid = '';
        if (isProvisioningByAdmin) {
          const secApp = initializeApp(fbConfigResolved, 'snbds-prov-' + Date.now());
          const secAuth = getAuth(secApp);
          try {
            const cred = await createUserWithEmailAndPassword(secAuth, email, pw);
            uid = cred.user.uid;
            await signOut(secAuth);
          } finally {
            await deleteApp(secApp).catch(() => {});
          }
        } else {
          suppressAnonAutoSignIn = true;
          const cred = await createUserWithEmailAndPassword(fbAuth, email, pw);
          uid = cred.user.uid;
          suppressAnonAutoSignIn = false;
        }

        await setDoc(doc(fbDb, 'users', uid), {
          id: nid,
          uid,
          username: uname,
          name,
          email,
          phone,
          city,
          role: safeRole,
          blood_group: safeRole === 'donor' ? bg : '',
          available: isAvail,
          age: input.age ? String(input.age) : '',
          gender: String(input.gender || ''),
          address: String(input.address || '').trim(),
          hospital_id: null,
          source: action === 'portal_register_person' ? 'Registered via Portal' : 'Self-registered',
          created_at: new Date().toISOString().slice(0, 10)
        });
        await setDoc(doc(fbDb, 'usernames', uname), { email, role: safeRole, uid });
        if (safeRole === 'donor' && (input.publish_donor || isAvail)) {
          const oid = nextNumericId(currentState.donorOffers);
          await setDoc(doc(fbDb, 'donor_offers', 'o_' + oid), {
            id: oid,
            donor_user_id: nid,
            donorUid: uid,
            donor_name: name,
            donor_phone: phone,
            donor_email: email,
            blood_group: bg,
            city,
            district: String(input.address || '').trim(),
            age: input.age ? String(input.age) : '',
            gender: String(input.gender || ''),
            address: String(input.address || '').trim(),
            notes: String(input.address || '').trim() || (isSo ? 'Diyaar u ah dhiig-bixin' : 'Available for blood donation'),
            is_active: true,
            created_at: new Date().toISOString().slice(0, 10)
          });
        }
        return await refresh(isSo ? 'Akoonkaaga Firebase waa la keydiyey!' : 'Account created and saved to Cloud Firestore!');
      }

      case 'register_hospital': {
        const hName = String(input.hospital_name || '').trim();
        const email = String(input.email || '').trim().toLowerCase();
        const pw = String(input.password || '');
        const rawUname = cleanUsernameKey(input.username || '');
        const methods = Array.isArray(input.issuing_methods) ? input.issuing_methods : [];
        if (!hName || !email.includes('@') || pw.length < 8 || !methods.length) {
          return { ok: false, msg: isSo ? 'Buuxi magaca isbitaalka, email sax ah, password 8+ xaraf, iyo qaabka bixinta.' : 'Complete hospital name, valid email, password (8+ chars), and issuing methods.' };
        }
        const hid = nextNumericId(currentState.hospitals);
        const uidNum = nextNumericId(currentState.people);
        const uname = rawUname || ('hosp' + hid);

        const isProvisioningByAdmin = action === 'portal_register_person' &&
          meUser && ['owner', 'admin'].includes(meUser.role) && fbConfigResolved;

        let uid = '';
        if (isProvisioningByAdmin) {
          const secApp = initializeApp(fbConfigResolved, 'snbds-prov-' + Date.now());
          const secAuth = getAuth(secApp);
          try {
            const cred = await createUserWithEmailAndPassword(secAuth, email, pw);
            uid = cred.user.uid;
            await signOut(secAuth);
          } finally {
            await deleteApp(secApp).catch(() => {});
          }
        } else {
          suppressAnonAutoSignIn = true;
          const cred = await createUserWithEmailAndPassword(fbAuth, email, pw);
          uid = cred.user.uid;
          suppressAnonAutoSignIn = false;
        }

        await setDoc(doc(fbDb, 'hospitals', 'h_' + hid), {
          id: hid,
          name: hName,
          city: String(input.city || 'Mogadishu').trim(),
          district: String(input.district || '').trim(),
          address: String(input.address || '').trim(),
          phone: String(input.phone || '').trim(),
          email,
          image_url: String(input.image_url || '').trim(),
          working_hours: String(input.working_hours || '24/7 Emergency Blood Bank').trim(),
          yearly_served_stats: String(input.yearly_served_stats || 'Newly registered blood bank').trim(),
          issuing_methods: methods,
          issuing_notes: String(input.issuing_notes || '').trim(),
          stock: {},
          needs: {},
          ownerUid: uid
        });

        await setDoc(doc(fbDb, 'users', uid), {
          id: uidNum,
          uid,
          username: uname,
          name: hName,
          email,
          phone: String(input.phone || '').trim(),
          city: String(input.city || 'Mogadishu').trim(),
          role: 'hospital',
          blood_group: '',
          available: true,
          age: '',
          gender: '',
          address: String(input.address || '').trim(),
          hospital_id: hid,
          source: 'Hospital Self-registered',
          created_at: new Date().toISOString().slice(0, 10)
        });
        await setDoc(doc(fbDb, 'usernames', uname), { email, role: 'hospital', uid });
        return await refresh(isSo ? 'Isbitaalka waxaa lagu keydiyey Firebase!' : 'Hospital registered in Cloud Firestore!');
      }

      case 'hosp_add_stock':
      case 'hosp_set_stock': {
        if (!meUser || meUser.role !== 'hospital' || !meUser.hospital_id) {
          return { ok: false, msg: 'Hospital sign-in required' };
        }
        const hosp = (currentState.hospitals || []).find(h => h.id === meUser.hospital_id);
        const hRef = doc(fbDb, 'hospitals', (hosp && hosp._docId) ? hosp._docId : ('h_' + meUser.hospital_id));
        const bg = String(input.blood_group || '');
        const units = parseInt(input.units, 10) || 0;
        await runTransaction(fbDb, async (tx) => {
          const hSnap = await tx.get(hRef);
          if (!hSnap.exists()) throw new Error('Hospital not found');
          const stock = { ...(hSnap.data().stock || {}) };
          stock[bg] = action === 'hosp_add_stock'
            ? Math.max(0, (parseInt(stock[bg], 10) || 0) + Math.max(1, units))
            : Math.max(0, units);
          tx.update(hRef, { stock });
        });
        return await refresh(isSo ? 'Keydka dhiigga waa lagu keydiyey Firebase!' : 'Blood stock saved in Firestore!');
      }

      case 'hosp_update_need': {
        if (!meUser || meUser.role !== 'hospital' || !meUser.hospital_id) {
          return { ok: false, msg: 'Hospital sign-in required' };
        }
        const hosp = (currentState.hospitals || []).find(h => h.id === meUser.hospital_id);
        const hRef = doc(fbDb, 'hospitals', (hosp && hosp._docId) ? hosp._docId : ('h_' + meUser.hospital_id));
        const bg = String(input.blood_group || '');
        const units = parseInt(input.units, 10) || 0;
        const urgency = String(input.urgency || 'urgent');
        const notes = String(input.notes || '').trim();
        await runTransaction(fbDb, async (tx) => {
          const hSnap = await tx.get(hRef);
          if (!hSnap.exists()) throw new Error('Hospital not found');
          const needs = { ...(hSnap.data().needs || {}) };
          if (units <= 0) delete needs[bg];
          else needs[bg] = { units, urgency, notes };
          tx.update(hRef, { needs });
        });
        return await refresh(isSo ? 'Baahida dhiigga waa la keydiyey!' : 'Blood need updated!');
      }

      case 'hosp_update_methods': {
        if (!meUser || meUser.role !== 'hospital' || !meUser.hospital_id) {
          return { ok: false, msg: 'Hospital sign-in required' };
        }
        const hosp = (currentState.hospitals || []).find(h => h.id === meUser.hospital_id);
        const hRef = doc(fbDb, 'hospitals', (hosp && hosp._docId) ? hosp._docId : ('h_' + meUser.hospital_id));
        await updateDoc(hRef, {
          working_hours: String(input.working_hours || '').trim(),
          yearly_served_stats: String(input.yearly_served_stats || '').trim(),
          issuing_methods: Array.isArray(input.issuing_methods) ? input.issuing_methods : [],
          issuing_notes: String(input.issuing_notes || '').trim()
        });
        return await refresh(isSo ? 'Xogta isbitaalka waa la keydiyey!' : 'Hospital hours & issuing methods saved!');
      }

      case 'hosp_donation_status': {
        const dep = (currentState.hospitalDonations || []).find(x => x.id === Number(input.donation_id));
        if (!dep) return { ok: false, msg: 'Donation not found' };
        const dRef = doc(fbDb, 'hospital_donations', dep._docId || ('d_' + dep.id));
        const hosp = (currentState.hospitals || []).find(h => h.id === dep.hospital_id);
        const hRef = doc(fbDb, 'hospitals', (hosp && hosp._docId) ? hosp._docId : ('h_' + dep.hospital_id));
        const nextSt = String(input.status || 'pending');
        await runTransaction(fbDb, async (tx) => {
          const dSnap = await tx.get(dRef);
          if (!dSnap.exists()) throw new Error('Donation not found');
          const dData = dSnap.data();
          const hSnap = await tx.get(hRef);
          if (nextSt === 'completed' && !dData.stock_credited && hSnap.exists()) {
            const stock = { ...(hSnap.data().stock || {}) };
            const bg = dData.blood_group;
            stock[bg] = (parseInt(stock[bg], 10) || 0) + (parseInt(dData.units, 10) || 1);
            tx.update(hRef, { stock });
            tx.update(dRef, { status: 'completed', stock_credited: true });
          } else {
            tx.update(dRef, { status: nextSt });
          }
        });
        return await refresh(isSo ? 'Xaaladda dhiig-dhigista waa la cusbooneysiiyey!' : 'Donation status updated in Firestore!');
      }

      case 'hosp_confirm_order': {
        const ord = (currentState.hospitalPatientOrders || []).find(x => x.id === Number(input.order_id));
        if (!ord) return { ok: false, msg: 'Order not found' };
        const given = parseInt(input.units_given, 10) || 0;
        if (given < 1) return { ok: false, msg: isSo ? 'Fadlan geli tiro sax ah.' : 'Enter valid units.' };
        const oRef = doc(fbDb, 'hospital_patient_requests', ord._docId || ('p_' + ord.id));
        const hosp = (currentState.hospitals || []).find(h => h.id === ord.hospital_id);
        const hRef = doc(fbDb, 'hospitals', (hosp && hosp._docId) ? hosp._docId : ('h_' + ord.hospital_id));

        await runTransaction(fbDb, async (tx) => {
          const oSnap = await tx.get(oRef);
          const hSnap = await tx.get(hRef);
          if (!oSnap.exists() || !hSnap.exists()) throw new Error('Order or hospital missing');
          const oData = oSnap.data();
          const reqUnits = parseInt(oData.units, 10) || 1;
          if (given > reqUnits) {
            throw new Error(isSo
              ? `Inta la codsaday (${reqUnits} cutub) in ka badan lama bixin karo!`
              : `Cannot issue more than requested (${reqUnits} unit(s))!`);
          }
          const prevGiven = oData.status === 'confirmed' ? (parseInt(oData.units_given, 10) || 0) : 0;
          const diff = given - prevGiven;
          const stock = { ...(hSnap.data().stock || {}) };
          const avail = parseInt(stock[oData.blood_group], 10) || 0;
          if (diff > 0 && avail < diff) {
            throw new Error(isSo
              ? `Keydkaaga dhiigga (${oData.blood_group}) kuma filna! Waxaa kuugu jira ${avail} cutub oo keliya.`
              : `Insufficient ${oData.blood_group} stock (${avail} available).`);
          }
          stock[oData.blood_group] = Math.max(0, avail - diff);
          tx.update(hRef, { stock });
          tx.update(oRef, {
            status: 'confirmed',
            units_given: given,
            confirmed_at: new Date().toISOString().slice(0, 10)
          });
        });
        return await refresh(isSo ? 'La xaqiijiyey! Dhiigga la siiyey si toos ah ayaa looga jaray keydka.' : 'Confirmed and automatically deducted from Firestore blood stock!');
      }

      case 'hosp_order_status': {
        const ord = (currentState.hospitalPatientOrders || []).find(x => x.id === Number(input.order_id));
        if (!ord || (Number(ord.units_given) || 0) > 0) {
          return { ok: false, msg: isSo ? 'Dalab dhiig la siiyey lama beddeli karo.' : 'Cannot override supplied order.' };
        }
        await updateDoc(doc(fbDb, 'hospital_patient_requests', ord._docId || ('p_' + ord.id)), {
          status: String(input.status || 'pending')
        });
        return await refresh(isSo ? 'Xaaladda dalabka waa la cusbooneysiiyey.' : 'Order status updated.');
      }

      case 'toggle_availability': {
        if (!meUser) return { ok: false, msg: 'Sign in required' };
        await updateDoc(doc(fbDb, 'users', meUser._docId || meUser.uid), { available: !meUser.available });
        return await refresh(isSo ? 'Xaaladdaada waa la cusbooneysiiyey.' : 'Availability updated.');
      }

      case 'accept_request': {
        if (!meUser) return { ok: false, msg: 'Sign in required' };
        const req = (currentState.requests || []).find(x => x.id === Number(input.request_id));
        if (!req) return { ok: false, msg: 'Request not found' };
        await updateDoc(doc(fbDb, 'blood_requests', req._docId || ('r_' + req.id)), {
          status: 'accepted',
          accepted_donor_id: meUser.id,
          accepted_donor_uid: meUser.uid,
          helper_note: `${meUser.name} (${meUser.role}) · ${meUser.phone}`
        });
        return await refresh(isSo ? 'Mahadsanid! Waad aqbashay codsiga.' : 'Request accepted!');
      }

      case 'submit_blood_request': {
        const hid = Number(input.hospital_id) || 0;
        const hosp = (currentState.hospitals || []).find(h => h.id === hid);
        if (!hosp) return { ok: false, msg: isSo ? 'Fadlan dooro isbitaal.' : 'Please select a hospital.' };
        const hospDocId = hosp._docId || ('h_' + hosp.id);
        const scope = String(input.scope || 'public');
        const realUid = (fbAuth.currentUser && !fbAuth.currentUser.isAnonymous) ? fbAuth.currentUser.uid : null;

        if (scope === 'private') {
          const oid = nextNumericId(currentState.hospitalPatientOrders);
          await setDoc(doc(fbDb, 'hospital_patient_requests', 'p_' + oid), {
            id: oid,
            hospital_id: hosp.id,
            hospitalDocId: hospDocId,
            hospitalOwnerUid: hosp.ownerUid || '',
            patient_user_id: meUser ? meUser.id : null,
            patientUid: realUid,
            patient_name: String(input.requester_name || '').trim(),
            patient_phone: String(input.requester_phone || '').trim(),
            patient_email: meUser ? meUser.email : '',
            patient_city: String(input.city || hosp.city).trim(),
            patient_address: String(input.location || '').trim(),
            reason: String(input.reason || '').trim(),
            blood_group: String(input.blood_group || ''),
            units: Math.max(1, Math.min(20, parseInt(input.units, 10) || 1)),
            units_given: 0,
            issuing_method: 'Direct Blood Bank Pickup',
            urgency: String(input.urgency || 'urgent'),
            needed_date: String(input.needed_date || new Date().toISOString().slice(0, 10)),
            notes: String(input.location || '').trim(),
            is_private: true,
            status: 'pending',
            confirmed_at: '',
            created_at: new Date().toISOString().slice(0, 10)
          });
          return await refresh(isSo ? `Codsigaaga gaarka ah waxaa loo diray KELIYA ${hosp.name}!` : `Private request sent ONLY to ${hosp.name}!`);
        }

        const rid = nextNumericId(currentState.requests);
        await setDoc(doc(fbDb, 'blood_requests', 'r_' + rid), {
          id: rid,
          patient_id: meUser ? meUser.id : null,
          patientUid: realUid,
          requester_name: String(input.requester_name || '').trim(),
          requester_phone: String(input.requester_phone || '').trim(),
          blood_group: String(input.blood_group || ''),
          units: Math.max(1, Math.min(20, parseInt(input.units, 10) || 1)),
          hospital: hosp.name,
          hospital_id: hosp.id,
          hospitalDocId: hospDocId,
          hospitalOwnerUid: hosp.ownerUid || '',
          city: String(input.city || hosp.city).trim(),
          location: String(input.location || '').trim(),
          reason: String(input.reason || '').trim(),
          needed_date: String(input.needed_date || new Date().toISOString().slice(0, 10)),
          urgency: String(input.urgency || 'urgent'),
          notes: '',
          is_private: false,
          published_by_staff: true,
          status: 'pending',
          accepted_donor_id: null,
          accepted_donor_uid: null,
          helper_note: ''
        });
        return await refresh(isSo ? `Codsigaaga oo wata sawirka ${hosp.name} hadda website-ka ayuu ku jiraa!` : `Your blood request with ${hosp.name}'s photo is now LIVE!`);
      }

      case 'submit_donor_offer': {
        const scope = String(input.scope || 'public');
        const hid = Number(input.hospital_id) || 0;
        const hosp = hid ? (currentState.hospitals || []).find(h => h.id === hid) : null;
        const realUid = (fbAuth.currentUser && !fbAuth.currentUser.isAnonymous) ? fbAuth.currentUser.uid : null;

        if (scope === 'hospital') {
          if (!hosp) return { ok: false, msg: isSo ? 'Fadlan dooro isbitaal.' : 'Please select a hospital.' };
          const hospDocId = hosp._docId || ('h_' + hosp.id);
          const did = nextNumericId(currentState.hospitalDonations);
          await setDoc(doc(fbDb, 'hospital_donations', 'd_' + did), {
            id: did,
            hospital_id: hosp.id,
            hospitalDocId: hospDocId,
            hospitalOwnerUid: hosp.ownerUid || '',
            donor_user_id: meUser ? meUser.id : null,
            donorUid: realUid,
            donor_name: String(input.name || '').trim(),
            donor_phone: String(input.phone || '').trim(),
            donor_email: String(input.email || '').trim().toLowerCase(),
            donor_city: String(input.city || 'Mogadishu').trim(),
            donor_district: String(input.district || '').trim(),
            donor_age: input.age ? String(input.age) : '',
            donor_gender: String(input.gender || ''),
            blood_group: String(input.blood_group || ''),
            units: Math.max(1, Math.min(5, parseInt(input.units, 10) || 1)),
            preferred_date: String(input.preferred_date || new Date().toISOString().slice(0, 10)),
            notes: `${String(input.district || '').trim()} · ${String(input.notes || '').trim()}`,
            confirmed_donor: true,
            stock_credited: false,
            status: 'pending',
            created_at: new Date().toISOString().slice(0, 10)
          });
        }
        if (scope === 'public' || input.also_public) {
          const oid = nextNumericId(currentState.donorOffers);
          await setDoc(doc(fbDb, 'donor_offers', 'o_' + oid), {
            id: oid,
            donor_user_id: meUser ? meUser.id : null,
            donorUid: realUid,
            donor_name: String(input.name || '').trim(),
            donor_phone: String(input.phone || '').trim(),
            donor_email: String(input.email || '').trim().toLowerCase(),
            blood_group: String(input.blood_group || ''),
            city: String(input.city || 'Mogadishu').trim(),
            district: String(input.district || '').trim(),
            age: input.age ? String(input.age) : '',
            gender: String(input.gender || ''),
            address: String(input.district || '').trim(),
            notes: String(input.notes || '').trim() || (isSo ? 'Diyaar u ah dhiig-bixin' : 'Ready to donate'),
            is_active: true,
            created_at: new Date().toISOString().slice(0, 10)
          });
        }
        return await refresh(isSo ? 'Xogtaada waa lagu keydiyey Firebase Database!' : 'Saved to Cloud Firestore!');
      }

      case 'submit_hospital_order': {
        const hid = Number(input.hospital_id) || 0;
        const hosp = (currentState.hospitals || []).find(h => h.id === hid);
        if (!hosp) return { ok: false, msg: 'Hospital not found' };
        const hospDocId = hosp._docId || ('h_' + hosp.id);
        let activeUser = meUser;
        let activeUid = (fbAuth.currentUser && !fbAuth.currentUser.isAnonymous) ? fbAuth.currentUser.uid : null;
        if (!activeUser) {
          const pEmail = String(input.patient_email || '').trim().toLowerCase();
          const pw = (input.password && String(input.password).length >= 8) ? String(input.password) : '12345678';
          if (pEmail.includes('@')) {
            try {
              suppressAnonAutoSignIn = true;
              const cred = await createUserWithEmailAndPassword(fbAuth, pEmail, pw);
              suppressAnonAutoSignIn = false;
              activeUid = cred.user.uid;
              const nid = nextNumericId(currentState.people);
              const uname = cleanUsernameKey(pEmail.split('@')[0] + nid);
              activeUser = {
                id: nid,
                uid: activeUid,
                username: uname,
                name: String(input.patient_name || '').trim(),
                email: pEmail,
                phone: String(input.patient_phone || '').trim(),
                city: String(input.patient_city || hosp.city).trim(),
                role: 'patient',
                blood_group: String(input.blood_group || ''),
                available: false,
                age: '',
                gender: '',
                address: String(input.patient_address || '').trim(),
                hospital_id: null,
                source: 'Registered at ' + hosp.name,
                created_at: new Date().toISOString().slice(0, 10)
              };
              await setDoc(doc(fbDb, 'users', activeUid), activeUser);
              await setDoc(doc(fbDb, 'usernames', uname), { email: pEmail, role: 'patient', uid: activeUid });
            } catch (_) {
              suppressAnonAutoSignIn = false;
            }
          }
        }
        const oid = nextNumericId(currentState.hospitalPatientOrders);
        await setDoc(doc(fbDb, 'hospital_patient_requests', 'p_' + oid), {
          id: oid,
          hospital_id: hosp.id,
          hospitalDocId: hospDocId,
          hospitalOwnerUid: hosp.ownerUid || '',
          patient_user_id: activeUser ? activeUser.id : null,
          patientUid: activeUid,
          patient_name: String(input.patient_name || '').trim(),
          patient_phone: String(input.patient_phone || '').trim(),
          patient_email: String(input.patient_email || '').trim().toLowerCase(),
          patient_city: String(input.patient_city || hosp.city).trim(),
          patient_address: String(input.patient_address || '').trim(),
          reason: String(input.reason || '').trim(),
          blood_group: String(input.blood_group || ''),
          units: Math.max(1, Math.min(20, parseInt(input.units, 10) || 1)),
          units_given: 0,
          issuing_method: String(input.issuing_method || 'Direct Blood Bank Pickup'),
          urgency: String(input.urgency || 'urgent'),
          needed_date: String(input.needed_date || new Date().toISOString().slice(0, 10)),
          notes: String(input.patient_address || '').trim(),
          is_private: Boolean(input.is_private),
          status: 'pending',
          confirmed_at: '',
          created_at: new Date().toISOString().slice(0, 10)
        });
        return await refresh(isSo ? `Isbitaalka (${hosp.name}) ayaad iska diiwaangelisay, dalabkaaguna Firebase ayuu galay!` : `Registered at ${hosp.name} and blood order saved to Firestore!`);
      }

      case 'create_broadcast': {
        if (!meUser || !['staff', 'admin', 'owner'].includes(meUser.role)) return { ok: false, msg: 'Staff access required' };
        const bid = nextNumericId(currentState.staffBroadcasts);
        await setDoc(doc(fbDb, 'staff_broadcasts', 'b_' + bid), {
          id: bid,
          hospital_id: input.hospital_id ? Number(input.hospital_id) : null,
          broadcast_type: String(input.broadcast_type || 'hospital_need'),
          blood_group: String(input.blood_group || ''),
          title: String(input.title || '').trim(),
          message: String(input.message || '').trim(),
          location: String(input.location || '').trim(),
          reason: String(input.reason || '').trim(),
          is_active: true,
          created_at: new Date().toISOString().slice(0, 10)
        });
        return await refresh(isSo ? 'Fariinta shaqaalaha waa la soo bandhigay!' : 'Blood alert published!');
      }

      case 'toggle_broadcast': {
        const b = (currentState.staffBroadcasts || []).find(x => x.id === Number(input.id));
        if (!b) return { ok: false, msg: 'Not found' };
        await updateDoc(doc(fbDb, 'staff_broadcasts', b._docId || ('b_' + b.id)), { is_active: !b.is_active });
        return await refresh('Updated.');
      }

      case 'delete_broadcast': {
        const b = (currentState.staffBroadcasts || []).find(x => x.id === Number(input.id));
        if (!b) return { ok: false, msg: 'Not found' };
        await deleteDoc(doc(fbDb, 'staff_broadcasts', b._docId || ('b_' + b.id)));
        return await refresh('Deleted.');
      }

      case 'toggle_req_publish': {
        const r = (currentState.requests || []).find(x => x.id === Number(input.id));
        if (!r) return { ok: false, msg: 'Not found' };
        await updateDoc(doc(fbDb, 'blood_requests', r._docId || ('r_' + r.id)), { published_by_staff: !(r.published_by_staff !== false) });
        return await refresh('Updated.');
      }

      case 'owner_update_credentials': {
        if (!meUser || meUser.role !== 'owner' || !fbAuth.currentUser) return { ok: false, msg: 'Owner sign-in required' };
        const uname = cleanUsernameKey(input.username || '');
        const email = String(input.email || '').trim().toLowerCase();
        const newPw = String(input.password || '');
        if (!uname || !email.includes('@')) return { ok: false, msg: isSo ? 'Username & Gmail sax ah waa qasab.' : 'Valid username and Gmail required.' };

        if (newPw) {
          if (newPw.length < 8) return { ok: false, msg: isSo ? 'Password-ku waa inuu ahaadaa 8+ xaraf.' : 'Password must be 8+ chars.' };
          await updatePassword(fbAuth.currentUser, newPw);
        }
        let emailNote = '';
        if (email !== String(fbAuth.currentUser.email || '').toLowerCase()) {
          await verifyBeforeUpdateEmail(fbAuth.currentUser, email);
          emailNote = isSo
            ? ` (Fiiro gaar ah: Xaqiiji link-ga Firebase u diray ${email} si login-ku u beddelmo!)`
            : ` (Please click the verification link Firebase sent to ${email} to finalize sign-in email update!)`;
        }
        await updateDoc(doc(fbDb, 'users', fbAuth.currentUser.uid), { username: uname, email });
        await setDoc(doc(fbDb, 'usernames', uname), { email, role: 'owner', uid: fbAuth.currentUser.uid });
        return await refresh((isSo ? 'Xogta Owner-ka waa la kaydiyey!' : 'Owner credentials updated!') + emailNote);
      }

      case 'owner_save_hero_photo': {
        if (!meUser || meUser.role !== 'owner') return { ok: false, msg: 'Owner access required' };
        const pubRef = doc(fbDb, 'site_settings', 'public');
        if (input.clear) {
          await setDoc(pubRef, { heroPhotoUrl: '', updatedAt: serverTimestamp() }, { merge: true });
          return await refresh(isSo ? 'Sawirka waa laga saaray.' : 'Hero photo removed.');
        }
        let finalUrl = String(input.hero_url || '').trim();
        if (formData instanceof FormData) {
          const f = formData.get('hero_file');
          if (f instanceof File) {
            finalUrl = await compressHeroDataUrl(f);
          }
        }
        if (!finalUrl) return { ok: false, msg: isSo ? 'Fadlan dooro sawir.' : 'Please choose a photo.' };
        await setDoc(pubRef, { heroPhotoUrl: finalUrl, updatedAt: serverTimestamp() }, { merge: true });
        return await refresh(isSo ? 'Sawirka bogga hore waa lagu kaydiyey Firebase!' : 'Hero photo saved to Cloud Firestore!');
      }

      case 'owner_reset_hospital_pass': {
        const target = (currentState.people || []).find(p => p.id === Number(input.user_id) && p.role === 'hospital');
        if (!target || !target.email) return { ok: false, msg: 'Hospital account not found' };
        await sendPasswordResetEmail(fbAuth, target.email);
        return await refresh(isSo
          ? `Link-ga dib-u-dejinta password-ka waxaa loo diray email-ka isbitaalka (${target.email}).`
          : `Password reset link sent to hospital email (${target.email}).`);
      }

      case 'save_edited_person': {
        if (!meUser || !['owner', 'admin'].includes(meUser.role)) return { ok: false, msg: 'Admin or Owner required' };
        const target = (currentState.people || []).find(p => p.id === Number(input.id));
        if (!target) return { ok: false, msg: 'User not found' };
        await updateDoc(doc(fbDb, 'users', target._docId || target.uid), {
          name: String(input.name || '').trim(),
          email: String(input.email || '').trim().toLowerCase(),
          phone: String(input.phone || '').trim(),
          city: String(input.city || '').trim(),
          role: meUser.role === 'owner' ? String(input.role || target.role) : (target.role === 'owner' ? 'owner' : String(input.role || target.role)),
          blood_group: String(input.blood_group || ''),
          address: String(input.address || '').trim()
        });
        return await refresh(isSo ? 'Xogta waa la cusbooneysiiyey!' : 'User details updated!');
      }

      case 'delete_person': {
        if (!meUser || !['owner', 'admin'].includes(meUser.role)) return { ok: false, msg: 'Access denied' };
        const target = (currentState.people || []).find(p => p.id === Number(input.id));
        if (!target || target.id === meUser.id) return { ok: false, msg: 'Cannot delete this account' };
        await deleteDoc(doc(fbDb, 'users', target._docId || target.uid));
        return await refresh(isSo ? 'Akoonka waa la tirtiray.' : 'Account deleted.');
      }

      case 'ask_question': {
        const qid = nextNumericId(currentState.questions);
        await setDoc(doc(fbDb, 'questions', 'q_' + qid), {
          id: qid,
          name: String(input.name || '').trim(),
          phone: String(input.phone || '').trim(),
          email: String(input.email || '').trim(),
          subject: String(input.subject || '').trim(),
          question: String(input.question || '').trim(),
          reply: '',
          status: 'pending',
          created_at: new Date().toISOString().slice(0, 10)
        });
        return await refresh(isSo ? 'Su\'aashaada waa la keydiyey!' : 'Question saved to Cloud Firestore!');
      }

      case 'reply_question': {
        if (!meUser || !['staff', 'admin', 'owner'].includes(meUser.role)) return { ok: false, msg: 'Staff/Admin required' };
        const q = (currentState.questions || []).find(x => x.id === Number(input.id));
        if (!q) return { ok: false, msg: 'Question not found' };
        await updateDoc(doc(fbDb, 'questions', q._docId || ('q_' + q.id)), {
          reply: String(input.reply || '').trim(),
          status: 'answered'
        });
        return await refresh(isSo ? 'Jawaabta waa la keydiyey!' : 'Answer saved to Cloud Firestore!');
      }

      default:
        return { ok: false, msg: 'Unsupported action: ' + action };
    }
  } catch (err) {
    suppressAnonAutoSignIn = false;
    return { ok: false, msg: friendlyFirebaseError(err, isSo) };
  }
}

window.SNBDS_FIREBASE_BRIDGE = {
  async init(onStateUpdate) {
    const cfg = await resolveFirebaseConfig();
    if (!cfg) return false;

    fbConfigResolved = cfg;
    fbApp = initializeApp(cfg);
    fbAuth = getAuth(fbApp);
    fbDb = getFirestore(fbApp);
    fbProjectId = cfg.projectId || '';
    realtimeCb = onStateUpdate;

    const initialState = await fetchFullFirebaseState();
    onStateUpdate(initialState);
    attachRealtimeListeners(initialState);

    onAuthStateChanged(fbAuth, async (user) => {
      if (!user && suppressAnonAutoSignIn) return;
      try {
        const refreshed = await fetchFullFirebaseState();
        onStateUpdate(refreshed);
        attachRealtimeListeners(refreshed);
      } catch (_) {}
    });

    return true;
  },
  handleAction
};
