<script setup>
import apiClient from '@/axios.js';
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref, onMounted, watch, computed } from 'vue';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Checkbox from 'primevue/checkbox';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';
import { useRouter, useRoute } from 'vue-router';

const router = useRouter();
const route = useRoute();

// ✅ Form data
const form = ref({
  email: '',
  password: '',
  password_confirmation: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  contact_no: '',
  address: '',
  barangay: '',
  municipality: '',
  province: '',
  birth_day: '',
  role: null,
  status: 'pending',
});

const message = ref('');
const checked = ref(false);
const registerLoading = ref(false);

// Hard-lock the email to the verified value
const initialEmail = ref('');

// Restrict provinces and dependent cities
const PROVINCES = [
  { label: 'Laguna', value: 'Laguna' },
  { label: 'Batangas', value: 'Batangas' }
];
const CITIES_BY_PROVINCE = {
  Laguna: [
    { label: 'San Pedro', value: 'San Pedro' },
    { label: 'Binan', value: 'Binan' },
    { label: 'Sta Rosa', value: 'Sta Rosa' },
    { label: 'Cabuyao', value: 'Cabuyao' },
    { label: 'Calamba', value: 'Calamba' },
  ],
  Batangas: [
    { label: 'Sto Tomas', value: 'Sto Tomas' },
    { label: 'Balete', value: 'Balete' },
    { label: 'Mataas na kahoy', value: 'Mataas na kahoy' },
    { label: 'Lipa', value: 'Lipa' },
  ],
};
const cityOptions = computed(() => CITIES_BY_PROVINCE[form.value.province] || []);

// Barangays per city
const BARANGAYS_BY_CITY = {
  // Laguna
  'San Pedro': [
    'Bagong Silang','Calendola','Chrysanthemum','Cuyab','Estrella','Fatima','G.S.I.S.','Landayan','Langgam','Laram','Magsaysay','Maharlika','Narra','Nueva','Pacita I','Pacita II','Población','Riverside','Rosario','San Antonio','San Lorenzo','San Roque','San Vicente','Sampaguita Village','Santo Niño','United Bayanihan','United Better Living'
  ].map(b => ({ label: b, value: b })),
  'Binan': [
    'Biñan','Bungahan','Canlalay','Casile','De La Paz','Ganado','Langkiwa','Loma','Malaban','Malamig','Mampalasan','Platero','Poblacion','San Antonio','San Francisco Halang ','San Jose','San Vicente','Santo Domingo','Santo Niño','Soro-soro','Santo Tomas','Timbao','Tubigan','Zapote'
  ].map(b => ({ label: b, value: b })),
  'Sta Rosa': [
    'Aplaya','Balibago','Caingin','Dila','Dita','Don Jose','Ibaba','Kanluran (Poblacion Uno)','Labas','Macabling','Malitlit','Malusak (Poblacion Dos)','Market Area (Poblacion Tres)','Pooc','Pulong Santa Cruz','Santo Domingo','Sinalhan','Tagapo'
  ].map(b => ({ label: b, value: b })),
  'Cabuyao': [
    'Baclaran','Banaybanay','Banlic','Bigaa','Butong','Casile','Diezmo','Gulod','Mamatid','Marinig','Niugan','Pittland','Pulo','Sala','San Isidro','Barangay Uno (Pob.)','Barangay Dos (Pob.)','Barangay Tres (Pob.)'
  ].map(b => ({ label: b, value: b })),
  'Calamba': [
    'Bagong Kalsada','Bañadero','Banlic','Barandal','Batino','Bubuyan','Bucal','Bunggo','Burol','Camaligan','Canlubang','Halang','Hornalan','La Mesa','Laguerta','Lawa','Lecheria','Looc','Majada Labas','Makiling','Mapagong','Masili','Mayapa','Milagrosa','Paciano Rizal','Palingon and Lingga, Aplaya','Palo-Alto','Pansol','Parian','Poblacion','Prinza','Punta','Sampiruhan','San Cristobal','Turbina','Ulango','Uwisan'
  ].map(b => ({ label: b, value: b })),

  // Batangas
  'Sto Tomas': [
    'Poblacion I (Barangay I)','Poblacion II (Barangay II)','Poblacion III (Barangay III)','Poblacion IV (Barangay IV)',
    'San Agustin','San Antonio','San Bartolome','San Felix','San Fernando','San Francisco','San Isidro Norte','San Isidro Sur','San Joaquin','San Jose','San Juan','San Luis','San Miguel','San Pablo','San Pedro','San Rafael','San Roque','San Vicente',
    'Santa Ana','Santa Anastacia','Santa Clara','Santa Cruz','Santa Elena','Santa Maria','Santiago','Santa Teresita'
  ].map(b => ({ label: b, value: b })),
  'Balete': [
    'Alangilan','Calawit','Looc','Magapi','Makina','Malabanan','Paligawan','Palsara','Poblacion','Sala','Sampalocan','Solis','San Sebastian'
  ].map(b => ({ label: b, value: b })),
  'Mataas na kahoy': [
    'Barangay I (Pob.)','Barangay II (Pob.)','Barangay III (Pob.)','Barangay IV (Pob.)','Bayorbor','Bubuyan','Calingatan','Kinalaglagan'
  ].map(b => ({ label: b, value: b })),
  'Lipa': [
    'Adya','Anilao','Anilao-Labac','Antipolo del Norte','Antipolo del Sur','Bagong Pook','Balintawak','Banaybanay','Barangay 12','Bolbok','Bugtong na Pulo','Bulacnin','Bulaklakan','Calamias','Cumba','Dagatan','Duhatan','Halang','Inosloban','Kayumanggi','Latag','Lodlod','Lumbang','Mabini','Malagonlong','Malitlit','Marauoy','Mataas na Lupa','Munting Pulo','Pagolingin Bata','Pagolingin East','Pagolingin West','Pangao','Pinagkawitan','Pinagtongulan','Plaridel','Poblacion Barangay 1','Poblacion Barangay 10','Poblacion Barangay 11','Poblacion Barangay 2','Poblacion Barangay 3','Poblacion Barangay 4','Poblacion Barangay 5','Poblacion Barangay 6','Poblacion Barangay 7','Poblacion Barangay 8','Poblacion Barangay 9','Poblacion Barangay 9-A','Pusil','Quezon','Rizal','Sabang','Sampaguita','San Benito','San Carlos','San Celestino','San Francisco','San Guillermo','San Jose','San Lucas','San Salvador','San Sebastian','Santo Niño','Santo Toribio','Sapac','Sico','Talisay','Tambo','Tangob','Tanguay','Tibig','Tipacan'
  ].map(b => ({ label: b, value: b })),
};
const barangayOptions = computed(() => BARANGAYS_BY_CITY[form.value.municipality] || []);

// Inline field errors
const fieldErrors = ref({
  email: '',
  password: '',
  password_confirmation: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  contact_no: '',
  address: '',
  barangay: '',
  municipality: '',
  province: '',
  birth_day: '',
  role: '',
});

// Roles
const roles = ref([
  { label: 'Consumer', value: 'consumer' },
  { label: 'Rider', value: 'rider' },
]);

onMounted(() => {
  initialEmail.value = route.query.email || '';
  form.value.email = initialEmail.value;
  // NEW: prefill role if chosen earlier
  if (route.query?.role && ['consumer','rider'].includes(String(route.query.role))) {
    form.value.role = String(route.query.role);
  }
  // NEW: stash referral (if any) for rider final step prefill
  if (route.query?.ref) {
    localStorage.setItem('pendingReferralCode', String(route.query.ref));
  }
});

// Prevent any programmatic changes to email
watch(() => form.value.email, (nv) => {
  if (nv !== initialEmail.value) form.value.email = initialEmail.value;
});

// Helpers
const maxBirth = computed(() => {
  const now = new Date();
  const adult = new Date(now.getFullYear() - 18, now.getMonth(), now.getDate());
  return adult.toISOString().split('T')[0];
});

// NEW: Real-time formatting helpers
const normalizeWhitespace = (s) => String(s || '').replace(/\s+/g, ' ').trim();
const trimAndValidate = (field) => {
  if (form.value[field] != null) form.value[field] = normalizeWhitespace(form.value[field]);
  validateField(field);
};

const normalizePhone = (raw) => {
  let n = String(raw || '').replace(/\D/g, '');
  // Accept 09XXXXXXXXX or 9XXXXXXXXX or 639XXXXXXXXX
  if (n.startsWith('09') && n.length >= 11) n = '639' + n.slice(2);
  else if (n.startsWith('9') && n.length === 10) n = '639' + n;     // 9XXXXXXXXX -> 639XXXXXXXXX
  else if (n.startsWith('63')) n = '63' + n.slice(2);               // ensure 63 prefix only once
  if (!n.startsWith('63')) n = n;                                   // leave other country codes alone (shouldn’t happen here)
  return n.startsWith('63') ? `+${n.slice(0, 12)}` : raw;           // +639XXXXXXXXX (13 chars total)
};
const contactPreview = computed(() => normalizePhone(form.value.contact_no || ''));
const onContactBlur = () => {
  form.value.contact_no = normalizePhone(form.value.contact_no);
  validateField('contact_no');
};

// REPLACE: formatName to also collapse spaces/hyphens
const formatName = (field) => {
  if (!form.value[field]) return;
  let val = form.value[field]
    .replace(/[0-9]/g, '')            // remove digits
    .replace(/[^A-Za-zÀ-ÖØ-öø-ÿ\s\-'.]/g, '') // keep letters and basic punctuation
    .replace(/\s+/g, ' ')             // collapse spaces
    .replace(/\-+/g, '-')             // collapse hyphens
    .trim();
  val = val.replace(/(?:^|[\s\-'])\S/g, (c) => c.toUpperCase());
  form.value[field] = val;
};

// UPDATE: formatContact keeps only allowed chars live; normalization happens on blur
const formatContact = (event) => {
  let val = String(event.target.value || '').replace(/[^\d+]/g, '');
  if (val.length > 16) val = val.slice(0, 16);
  form.value.contact_no = val;
};

// NEW: password live checklist
const pwRules = computed(() => {
  const p = String(form.value.password || '');
  return {
    length: p.length >= 8,
    upper: /[A-Z]/.test(p),
    lower: /[a-z]/.test(p),
    number: /\d/.test(p),
    symbol: /[@$!%*#?&^._-]/.test(p),
  };
});
const ruleCls = (ok) => ok ? 'text-green-600' : 'text-gray-500';

// UPDATE: tighter validation rules
function validateField(name) {
  const v = form.value;
  const set = (msg = '') => (fieldErrors.value[name] = msg);

  switch (name) {
    case 'first_name':
      set(!v.first_name ? 'First name is required.' :
        !/^[\p{L}\s\-'.]+$/u.test(v.first_name) ? 'Only letters, spaces, hyphens, apostrophes, dots.' : '');
      break;
    case 'last_name':
      set(!v.last_name ? 'Last name is required.' :
        !/^[\p{L}\s\-'.]+$/u.test(v.last_name) ? 'Only letters, spaces, hyphens, apostrophes, dots.' : '');
      break;
    case 'middle_name':
      set(v.middle_name && !/^[\p{L}\s\-'.]+$/u.test(v.middle_name) ? 'Only letters, spaces, hyphens, apostrophes, dots.' : '');
      break;
    case 'email':
      set(!v.email ? 'Email is required.' :
        !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email) ? 'Enter a valid email.' : '');
      break;
    case 'password': {
      if (!v.password) return set('Password is required.');
      const strong = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/;
      set(!strong.test(v.password) ? 'Password must include upper, lower, number, symbol and be at least 8 chars.' : '');
      if (v.password_confirmation) validateField('password_confirmation');
      break;
    }
    case 'password_confirmation':
      set(v.password_confirmation !== v.password ? 'Passwords do not match.' : '');
      break;
    case 'contact_no':
      set(!v.contact_no ? 'Contact number is required.' :
        !/^(?:\+639|09)\d{9}$/.test(v.contact_no) ? 'Use 09XXXXXXXXX or +639XXXXXXXXX.' : '');
      break;
    case 'province':
      set(!v.province ? 'Province is required.' :
        !['Laguna', 'Batangas'].includes(v.province) ? 'Select Laguna or Batangas only.' : '');
      break;
    case 'municipality': {
      const allowed = CITIES_BY_PROVINCE[v.province] || [];
      const valid = allowed.some(c => c.value === v.municipality);
      set(!v.municipality ? 'City is required.' : (!valid ? 'Select a valid city for the chosen province.' : ''));
      break;
    }
    case 'barangay': {
      const allowed = BARANGAYS_BY_CITY[v.municipality] || [];
      const valid = allowed.some(b => b.value === v.barangay);
      set(!v.barangay ? 'Barangay is required.' : (!valid ? 'Select a valid barangay for the chosen city.' : ''));
      break;
    }
    case 'address':
      set(!v.address ? 'Address is required.' : '');
      break;
    case 'birth_day': {
      if (!v.birth_day) return set('Birth date is required.');
      set(v.birth_day > maxBirth.value ? 'You must be at least 18 years old.' : '');
      break;
    }
    case 'role':
      set(!v.role ? 'Please select an account type.' : '');
      break;
    default:
      break;
  }
}

// Watchers for instant validation
[
  'first_name','middle_name','last_name','email',
  'password','password_confirmation','contact_no',
  'province','municipality','address','barangay',
  'birth_day','role'
].forEach(k => {
  watch(() => form.value[k], () => validateField(k));
});

// Reset city when province changes
watch(() => form.value.province, () => {
  form.value.municipality = '';
  form.value.barangay = '';
  validateField('province');
});
watch(() => form.value.municipality, () => {
  form.value.barangay = '';
  validateField('municipality');
});

// Keep quick validation for submit guard (uses first error for banner)
function validateClient(f) {
  const errs = [];
  // run all field-level validators once
  Object.keys(fieldErrors.value).forEach(k => validateField(k));
  Object.entries(fieldErrors.value).forEach(([k, msg]) => { if (msg) errs.push(msg); });

  return errs;
}

// Build "street, barangay, city, province"
const fullAddress = computed(() => {
  const street = (form.value.address || '').trim();
  const brgy = (form.value.barangay || '').trim();
  const city = (form.value.municipality || '').trim();
  const prov = (form.value.province || '').trim();
  return [street, brgy, city, prov].filter(Boolean).join(', ');
});

// ✅ Register function
const registerUser = async () => {
  const errs = validateClient(form.value);
  if (errs.length) {
    message.value = errs[0];
    requestAnimationFrame(() => {
      const el = document.querySelector('.p-invalid');
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    return;
  }
  registerLoading.value = true;
  try {
    // Store the initial registration payload locally; account is NOT created yet
    localStorage.setItem('pendingRegistration', JSON.stringify(form.value));

    // Route based on role to complete and accept Terms
    if (form.value.role === 'consumer') {
      router.push({ name: 'finalRegisterConsumer', query: { address: fullAddress.value } });
    } else if (form.value.role === 'rider') {
      router.push({ name: 'finalRegisterRider' });
    } else {
      message.value = 'Unknown account type.';
    }
  } catch (err) {
    console.error('❌ Registration staging error:', err);
    message.value = 'Something went wrong.';
  } finally {
    registerLoading.value = false;
  }
};

// Back handler
const goBack = () => {
  if (window.history.length > 1) router.back();
  else router.push({ name: 'register' });
};

// NEW: block digits in name inputs
const blockDigitsKeydown = (e) => {
  const k = e.key;
  // block 0-9 and numpad digits
  if (/^[0-9]$/.test(k) || (e.code && /^Numpad[0-9]$/.test(e.code))) {
    e.preventDefault();
  }
};
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
    <div class="flex flex-row gap-12 items-start justify-center">
      <!-- Back -->
      <div class="absolute left-4 top-4">
        <Button label="Back" icon="pi pi-arrow-left" text @click="goBack" />
      </div>

      <!-- FORM Container (Floating) -->
      <div class="flex flex-col items-center justify-center">
        <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
          <div class="w-full bg-surface-0 dark:bg-surface-900 py-10 px-6 sm:px-12" style="border-radius: 53px">
            <div class="text-center mb-6">
              <h2>🍄</h2>
              <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-2">Welcome to Mushketplace!</div>
              <span class="text-muted-color font-medium">Sign up to continue</span>
            </div>

            <!-- Two-column grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
              <!-- Left Column: Names, Email, Passwords, Contact -->
              <div>
                <!-- Names -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  First Name <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.first_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.first_name }}</span>
                </label>
                <InputText
                  v-model="form.first_name"
                  @keydown="blockDigitsKeydown"
                  @input="formatName('first_name')"
                  @blur="trimAndValidate('first_name')"
                  class="w-full md:w-full mb-4"
                  :class="{'p-invalid': fieldErrors.first_name}"
                />

                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Middle Name<span class="text-sm text-muted-color"> (leave as blank if not available)</span>
                  <span v-if="fieldErrors.middle_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.middle_name }}</span>
                </label>
                <InputText
                  v-model="form.middle_name"
                  @keydown="blockDigitsKeydown"
                  @input="formatName('middle_name')"
                  @blur="trimAndValidate('middle_name')"
                  class="w-full md:w-full mb-4"
                  :class="{'p-invalid': fieldErrors.middle_name}"
                />

                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Last Name <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.last_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.last_name }}</span>
                </label>
                <InputText
                  v-model="form.last_name"
                  @keydown="blockDigitsKeydown"
                  @input="formatName('last_name')"
                  @blur="trimAndValidate('last_name')"
                  class="w-full md:w-full mb-4"
                  :class="{'p-invalid': fieldErrors.last_name}"
                />

                <!-- Email (locked) -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Email <span class="text-red-500">*</span> <span class="text-sm text-muted-color">(locked after verification)</span>
                  <span v-if="fieldErrors.email" class="text-red-500 text-sm ml-2">- {{ fieldErrors.email }}</span>
                </label>
                <InputText v-model="form.email" :readonly="true" class="w-full md:w-full mb-4" :class="{'p-invalid': fieldErrors.email}" />

                <!-- Passwords -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Password <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.password" class="text-red-500 text-sm ml-2">- {{ fieldErrors.password }}</span>
                </label>
                <InputText
                  type="password"
                  v-model="form.password"
                  class="w-full md:w-full mb-2"
                  :class="{'p-invalid': fieldErrors.password}"
                />
                <!-- NEW: password checklist -->
                <ul class="mb-4 text-xs space-y-1">
                  <li :class="ruleCls(pwRules.length)"><i class="pi pi-check mr-1"></i>At least 8 characters</li>
                  <li :class="ruleCls(pwRules.upper)"><i class="pi pi-check mr-1"></i>Has uppercase letter</li>
                  <li :class="ruleCls(pwRules.lower)"><i class="pi pi-check mr-1"></i>Has lowercase letter</li>
                  <li :class="ruleCls(pwRules.number)"><i class="pi pi-check mr-1"></i>Has a number</li>
                  <li :class="ruleCls(pwRules.symbol)"><i class="pi pi-check mr-1"></i>Has a symbol (@ $ ! % * # ? & ^ . _ -)</li>
                </ul>

                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Confirm Password <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.password_confirmation" class="text-red-500 text-sm ml-2">- {{ fieldErrors.password_confirmation }}</span>
                </label>
                <InputText type="password" v-model="form.password_confirmation" class="w-full md:w-full mb-4" :class="{'p-invalid': fieldErrors.password_confirmation}" />

                <!-- Contact -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Contact Number <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.contact_no" class="text-red-500 text-sm ml-2">- {{ fieldErrors.contact_no }}</span>
                </label>
                <InputText
                  v-model="form.contact_no"
                  @input="formatContact"
                  @blur="onContactBlur"
                  maxlength="16"
                  class="w-full md:w-full mb-1"
                  :class="{'p-invalid': fieldErrors.contact_no}"
                />
                <!-- NEW: format hint and normalized preview -->
                <p class="text-xs text-gray-500 mb-3">
                  Format: 09XXXXXXXXX or +639XXXXXXXXX. Will save as
                  <span class="font-mono">{{ contactPreview }}</span>.
                </p>
              </div>

              <!-- Right Column: Location, Birth Date, Role, Remember, Submit -->
              <div>
                <!-- Province -> City -> Barangay -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2 mt-2">
                  Province <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.province" class="text-red-500 text-sm ml-2">- {{ fieldErrors.province }}</span>
                </label>
                <Select v-model="form.province" :options="PROVINCES" optionLabel="label" optionValue="value" placeholder="Select Province" class="w-full md:w-full mb-4" :class="{'p-invalid': fieldErrors.province}" />

                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  City <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.municipality" class="text-red-500 text-sm ml-2">- {{ fieldErrors.municipality }}</span>
                </label>
                <Select v-model="form.municipality" :options="cityOptions" optionLabel="label" optionValue="value" placeholder="Select City" class="w-full md:w-full mb-4" :class="{'p-invalid': fieldErrors.municipality}" />

                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Barangay <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.barangay" class="text-red-500 text-sm ml-2">- {{ fieldErrors.barangay }}</span>
                </label>
                <Select v-model="form.barangay" :options="barangayOptions" optionLabel="label" optionValue="value" placeholder="Select Barangay" class="w-full md:w-full mb-4" :disabled="!form.municipality" :class="{'p-invalid': fieldErrors.barangay}" />

                <!-- Street/House No. -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Street/House No. <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.address" class="text-red-500 text-sm ml-2">- {{ fieldErrors.address }}</span>
                </label>
                <InputText
                  v-model="form.address"
                  @blur="trimAndValidate('address')"
                  class="w-full md:w-full mb-4"
                  :class="{'p-invalid': fieldErrors.address}"
                />

                <!-- Birth Date -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Birth Date <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.birth_day" class="text-red-500 text-sm ml-2">- {{ fieldErrors.birth_day }}</span>
                </label>
                <InputText type="date" v-model="form.birth_day" :max="maxBirth" class="w-full md:w-full mb-4" :class="{'p-invalid': fieldErrors.birth_day}" />

                <!-- Account Type (read-only) -->
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Account Type <span class="text-red-500">*</span>
                  <span v-if="fieldErrors.role" class="text-red-500 text-sm ml-2">- {{ fieldErrors.role }}</span>
                </label>
                <div class="mb-4">
                  <span class="inline-block px-3 py-1 rounded bg-gray-100 text-gray-700 capitalize">{{ form.role }}</span>
                </div>

                <!-- Remember me -->
                <div class="flex items-center justify-between mt-2 mb-6 gap-8">
                  <div class="flex items-center">
                    <Checkbox v-model="checked" id="rememberme1" binary class="mr-2" />
                    <label for="rememberme1">Remember me</label>
                  </div>
                </div>

                <!-- Submit -->
                <Button label="Sign Up" class="w-full" @click="registerUser" />
                <p class="mt-4 text-center text-sm text-gray-600">{{ message }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Processing Spinner Dialog -->
      <Dialog v-model:visible="registerLoading" modal :closable="false" header="Processing">
        <div class="flex justify-center p-6">
          <ProgressSpinner strokeWidth="4" style="width:52px;height:52px" />
        </div>
      </Dialog>

      <!-- ...existing code for layout wrappers if any... -->

    </div>
  </div>
</template>

<style scoped>
.pi-eye {
  transform: scale(1.6);
  margin-right: 1rem;
}
.pi-eye-slash {
  transform: scale(1.6);
  margin-right: 1rem;
}
/* PrimeVue invalid state helper */
.p-invalid {
  border-color: #f87171 !important;
}
.text-red-500 { color: #ef4444; }
</style>
