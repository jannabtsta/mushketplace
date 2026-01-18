<script setup>
import { ref, onMounted, computed, watch } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import Select from 'primevue/select';
import { useRouter } from 'vue-router';
import Dialog from 'primevue/dialog';

const router = useRouter();

// Single form object
const form = ref({
  userId: null,
  email: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  role: null,
  contact_no: '',
  address: '',
  barangay: '',
  municipality: '',
  province: '',
  birth_day: '',
  // Rider details
  vehicle_mode: '',
  vehicle_color: '',
  vehicle_plate: '',
  license_number: '',
  license_expiry: ''
});

// Password change
const current_password = ref('');
const new_password = ref('');
const confirm_password = ref('');

// NEW: Suffix for contact number
const contact_suffix = ref('');

// NEW: Password visibility toggles
const showCurrentPassword = ref(false);
const showNewPassword = ref(false);
const showConfirmPassword = ref(false);

// NEW: Field errors
const fieldErrors = ref({});

// Force-change banner
const forcePasswordChange = ref(localStorage.getItem('force_password_change') === 'true');

const setAuthHeader = () => {
  const t = localStorage.getItem('token');
  if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
  else delete axios.defaults.headers.common['Authorization'];
};

// Helper: derive street-only from a full address by removing brgy/city/province if present
const stripTerm = (s, term) => {
  if (!s || !term) return s || '';
  const esc = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const re = new RegExp(`\\s*,?\\s*${esc}(?=\\s*[,]|$)`, 'gi');
  return (s || '').replace(re, '');
};
const cleanStreet = (full, brgy, city, prov) => {
  let out = String(full || '');
  out = stripTerm(out, brgy);
  out = stripTerm(out, city);
  out = stripTerm(out, prov);
  // remove duplicate commas/spaces
  out = out.replace(/\s*,\s*,+/g, ', ').replace(/(^,\s*|\s*,\s*$)/g, '').trim();
  return out;
};

async function loadUser() {
  try {
    setAuthHeader();
    const { data } = await axios.get('http://127.0.0.1:8000/api/user');
    let u = data?.data || data?.message || data?.user || data;
    if (!u || !u.id) return router.push({ name: 'login' });

    const rawContact = u.contact_no || u.contact_number || '';
    // Extract suffix for input field
    if (rawContact.startsWith('+63')) {
        contact_suffix.value = rawContact.substring(3);
    } else if (rawContact.startsWith('63')) {
        contact_suffix.value = rawContact.substring(2);
    } else if (rawContact.startsWith('0')) {
        contact_suffix.value = rawContact.substring(1);
    } else {
        contact_suffix.value = rawContact;
    }


    // Rider details: support both flat and nested (u.rider) structure
    const rider = u.rider || u;

    form.value = {
      userId: u.id,
      email: u.email || '',
      first_name: u.first_name || '',
      middle_name: u.middle_name || '',
      last_name: u.last_name || '',
      role: u.role || '',
      contact_no: rawContact,
      // CHANGED: store only street in the Address field to avoid re-appending parts
      address: cleanStreet(u.address || '', u.barangay || '', u.municipality || '', u.province || ''),
      barangay: u.barangay || '',
      municipality: u.municipality || '',
      province: u.province || '',
      birth_day: u.birth_day || '',
      // Rider details
      vehicle_mode: rider.vehicle_type || rider.vehicle_mode || '',
      vehicle_color: rider.vehicle_color || '',
      vehicle_plate: rider.vehicle_model || rider.vehicle_plate || '',
      license_number: rider.license_no || rider.license_number || '',
      license_expiry: rider.license_expiry || ''
    };

    try {
      localStorage.setItem('user', JSON.stringify(u));
      window.dispatchEvent(new Event('user-changed'));
    } catch {}
  } catch (e) {
    console.error('Failed to load user', e);
    router.push({ name: 'login' });
  }
}

const showDialog = ref(false);
const dialogMessage = ref('');
const showPasswordDialog = ref(false);
const passwordDialogMessage = ref('');

async function saveProfile() {
  if (!form.value.userId) return;

  // NEW: Run validation before saving
  validateAllFields();
  if (Object.values(fieldErrors.value).some(err => err)) {
    alert('Please fix the errors before saving.');
    return;
  }

  const norm = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();

  const payload = {
    first_name: norm(form.value.first_name),
    middle_name: norm(form.value.middle_name),
    last_name: norm(form.value.last_name),
    contact_no: `+63${contact_suffix.value}`,
    address: norm(form.value.address),
    barangay: norm(form.value.barangay),
    municipality: norm(form.value.municipality),
    province: norm(form.value.province),
    birth_day: form.value.birth_day || '',
    // Rider details (only if rider)
    ...(form.value.role === 'rider' ? {
      vehicle_mode: form.value.vehicle_mode,
      vehicle_color: form.value.vehicle_color,
      vehicle_plate: form.value.vehicle_plate,
      license_number: form.value.license_number,
      license_expiry: form.value.license_expiry
    } : {})
  };

  try {
    setAuthHeader();
    await axios.put(`http://127.0.0.1:8000/api/users/${form.value.userId}`, payload);
    await loadUser();
    dialogMessage.value = 'Profile updated successfully';
    showDialog.value = true;
  } catch (err) {
    console.error('Error updating profile', err);
    dialogMessage.value = err.response?.data?.errors ? 'Validation failed. Check inputs.' : 'Failed to update profile.';
    showDialog.value = true;
  }
}

async function changePassword() {
  if (!new_password.value || new_password.value !== confirm_password.value) {
    passwordDialogMessage.value = 'Passwords do not match.';
    showPasswordDialog.value = true;
    return;
  }
  try {
    setAuthHeader();
    const res = await axios.post('http://127.0.0.1:8000/api/user/change-password', {
      current_password: current_password.value,
      password: new_password.value,
      password_confirmation: confirm_password.value
    });
    if (res.status === 200) {
      localStorage.removeItem('force_password_change');
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      delete axios.defaults.headers.common['Authorization'];
      passwordDialogMessage.value = 'Password updated. Please login again.';
      showPasswordDialog.value = true;
    } else {
      passwordDialogMessage.value = res.data?.message || 'Failed to change password.';
      showPasswordDialog.value = true;
    }
  } catch (e) {
    passwordDialogMessage.value = e.response?.data?.message || 'Failed to change password.';
    showPasswordDialog.value = true;
  }
}

onMounted(loadUser);

// REUSE: same location lists as in Registration.vue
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

// CHANGED: get hardcoded Barangays from Registration.vue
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

// NEW: Reused validation and formatting from Registration.vue
const maxBirth = computed(() => {
  const now = new Date();
  const adult = new Date(now.getFullYear() - 18, now.getMonth(), now.getDate());
  return adult.toISOString().split('T')[0];
});

const blockDigitsKeydown = (e) => {
  if (/^[0-9]$/.test(e.key) || (e.code && /^Numpad[0-9]$/.test(e.code))) {
    e.preventDefault();
  }
};

const handleContactInput = (event) => {
    let val = event.target.value.replace(/\D/g, '');
    if (val.length > 10) {
        val = val.slice(0, 10);
    }
    contact_suffix.value = val;
};

const formatName = (field) => {
  if (!form.value[field]) return;
  let val = form.value[field]
    .replace(/[0-9]/g, '')
    .replace(/[^A-Za-zÀ-ÖØ-öø-ÿ\s\-'.]/g, '')
    .replace(/\s+/g, ' ')
    .replace(/\-+/g, '-')
    .trim();
  val = val.replace(/(?:^|[\s\-'])\S/g, (c) => c.toUpperCase());
  form.value[field] = val;
};

const validateField = (name) => {
  const v = form.value;
  const set = (msg = '') => (fieldErrors.value[name] = msg);

  switch (name) {
    case 'first_name':
      set(!v.first_name ? 'First name is required.' : !/^[\p{L}\s\-'.]+$/u.test(v.first_name) ? 'Invalid characters.' : '');
      break;
    case 'last_name':
      set(!v.last_name ? 'Last name is required.' : !/^[\p{L}\s\-'.]+$/u.test(v.last_name) ? 'Invalid characters.' : '');
      break;
    case 'middle_name':
      set(v.middle_name && !/^[\p{L}\s\-'.]+$/u.test(v.middle_name) ? 'Invalid characters.' : '');
      break;
    case 'birth_day':
      if (!v.birth_day) return set('Birth date is required.');
      set(v.birth_day > maxBirth.value ? 'You must be at least 18 years old.' : '');
      break;
  }
};

const validateAllFields = () => {
  validateField('first_name');
  validateField('last_name');
  validateField('middle_name');
  validateField('birth_day');
};

// Computed options
const cityOptions = computed(() => CITIES_BY_PROVINCE[form.value.province] || []);
const barangayOptions = computed(() => BARANGAYS_BY_CITY[form.value.municipality] || []);

// Reset dependent fields when parent changes
watch(() => form.value.province, () => {
  form.value.municipality = '';
  form.value.barangay = '';
});
watch(() => form.value.municipality, () => {
  form.value.barangay = '';
});
</script>

<template>
  <div class="bg-surface-50 dark:bg-surface-950 min-h-screen min-w-[100vw] flex items-center justify-center">
    <div class="w-full max-w-6xl px-4">
      <!-- Floating container effect -->
      <div style="border-radius: 56px; padding: 0.35rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
        <div class="bg-surface-0 dark:bg-surface-900 shadow-sm" style="border-radius: 53px">
          <!-- Inner content with reduced padding -->
          <div class="p-6 sm:p-8">
            <!-- Header (inside the floating card for compactness) -->
            <div class="text-center mb-6">
              <h2>🍄</h2>
              <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium">User Profile</div>
              <span class="text-muted-color font-medium">Update your information</span>
            </div>

            <!-- Two-column layout inside the floating card -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
              <!-- Left Column: Basic + Address -->
              <div>
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  First Name
                  <span v-if="fieldErrors.first_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.first_name }}</span>
                </label>
                <InputText v-model="form.first_name" class="w-full mb-4" @keydown="blockDigitsKeydown" @input="formatName('first_name')" @blur="validateField('first_name')" :class="{'p-invalid': fieldErrors.first_name}" />

                <label class="block text-xl font-medium mb-2">
                  Middle Name
                  <span v-if="fieldErrors.middle_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.middle_name }}</span>
                </label>
                <InputText v-model="form.middle_name" class="w-full mb-4" @keydown="blockDigitsKeydown" @input="formatName('middle_name')" @blur="validateField('middle_name')" :class="{'p-invalid': fieldErrors.middle_name}" />

                <label class="block text-xl font-medium mb-2">
                  Last Name
                  <span v-if="fieldErrors.last_name" class="text-red-500 text-sm ml-2">- {{ fieldErrors.last_name }}</span>
                </label>
                <InputText v-model="form.last_name" class="w-full mb-4" @keydown="blockDigitsKeydown" @input="formatName('last_name')" @blur="validateField('last_name')" :class="{'p-invalid': fieldErrors.last_name}" />

                <label class="block text-xl font-medium mb-2">Email</label>
                <div class="p-input-icon-right w-full mb-4">
                    <i class="pi pi-lock" />
                    <InputText v-model="form.email" type="email" class="w-full" :readonly="true" />
                </div>

                <label class="block text-xl font-medium mb-2">Contact Number</label>
                <div class="p-inputgroup w-full mb-4">
                    <span class="p-inputgroup-addon">+63</span>
                    <InputText :value="contact_suffix" @input="handleContactInput" placeholder="9xxxxxxxxx" maxlength="10" />
                </div>

                <label class="block text-xl font-medium mb-2">Address</label>
                <InputText v-model="form.address" class="w-full mb-4" />

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                  <div>
                    <label class="block text-xl font-medium mb-2">Province</label>
                    <Select
                      v-model="form.province"
                      :options="PROVINCES"
                      optionLabel="label"
                      optionValue="value"
                      placeholder="Select Province"
                      class="w-full"
                    />
                  </div>
                  <div>
                    <label class="block text-xl font-medium mb-2">Municipality</label>
                    <Select
                      v-model="form.municipality"
                      :options="cityOptions"
                      optionLabel="label"
                      optionValue="value"
                      placeholder="Select Municipality/City"
                      :disabled="!form.province"
                      class="w-full"
                    />
                  </div>
                  <div>
                    <label class="block text-xl font-medium mb-2">Barangay</label>
                    <Select
                      v-model="form.barangay"
                      :options="barangayOptions"
                      optionLabel="label"
                      optionValue="value"
                      placeholder="Select Barangay"
                      :disabled="!form.municipality"
                      class="w-full"
                    />
                  </div>
                </div>

                <label class="block text-xl font-medium mb-2 mt-4">
                  Birth Day
                  <span v-if="fieldErrors.birth_day" class="text-red-500 text-sm ml-2">- {{ fieldErrors.birth_day }}</span>
                </label>
                <InputText v-model="form.birth_day" type="date" class="w-full mb-6" :max="maxBirth" @blur="validateField('birth_day')" :class="{'p-invalid': fieldErrors.birth_day}" />

                <!-- Rider Details (only for rider) -->
                <template v-if="form.role === 'rider'">
                  <div class="mt-6 mb-2 text-lg font-semibold">Rider Details</div>
                  <label class="block text-xl font-medium mb-2">Vehicle Mode</label>
                  <InputText v-model="form.vehicle_mode" class="w-full mb-4" placeholder="e.g. Motorcycle, Bicycle" />

                  <label class="block text-xl font-medium mb-2">Vehicle Color</label>
                  <InputText v-model="form.vehicle_color" class="w-full mb-4" placeholder="e.g. Red, Blue" />

                  <label class="block text-xl font-medium mb-2">Vehicle Plate Number</label>
                  <InputText v-model="form.vehicle_plate" class="w-full mb-4" placeholder="e.g. ABC-1234" />

                  <label class="block text-xl font-medium mb-2">License Number</label>
                  <InputText v-model="form.license_number" class="w-full mb-4" placeholder="e.g. D1234567" />
                  </template>

                <div class="flex gap-4 mt-2">
                  <Button label="Save Profile" class="p-button-success" @click="saveProfile" />
                  <Button label="Cancel" class="p-button-secondary" @click="$router.push({ name: 'dashboard' })" />
                </div>
              </div>

              <!-- Right Column: Business + Account + Password -->
              <div>
                <label class="block text-xl font-medium mb-2">Account Type</label>
                <div class="mb-4">
                  <span class="inline-block px-3 py-1 rounded bg-gray-100 text-gray-700 capitalize">{{ form.role }}</span>
                </div>

                

                <!-- Force password change banner -->
                <div v-if="forcePasswordChange" class="mt-2 p-4 bg-yellow-100 border border-yellow-300 rounded">
                  <div class="text-sm font-semibold">Password reset required</div>
                  <div class="text-xs text-gray-700 mt-1">You are using a temporary password sent via email. Please update your password below.</div>
                </div>

                <!-- Change Password -->
                <div class="mt-6">
                  <h3 class="text-lg font-semibold mb-4">Change Password</h3>
                  <label class="block mb-2">Current Password</label>
                  <div class="p-input-icon-right w-full mb-3">
                    <i :class="showCurrentPassword ? 'pi pi-eye' : 'pi pi-eye-slash'" @click="showCurrentPassword = !showCurrentPassword" />
                    <InputText v-model="current_password" :type="showCurrentPassword ? 'text' : 'password'" class="w-full" />
                  </div>
                  <label class="block mb-2">New Password</label>
                  <div class="p-input-icon-right w-full mb-3">
                    <i :class="showNewPassword ? 'pi pi-eye' : 'pi pi-eye-slash'" @click="showNewPassword = !showNewPassword" />
                    <InputText v-model="new_password" :type="showNewPassword ? 'text' : 'password'" class="w-full" />
                  </div>
                  <label class="block mb-2">Confirm New Password</label>
                  <div class="p-input-icon-right w-full mb-4">
                    <i :class="showConfirmPassword ? 'pi pi-eye' : 'pi pi-eye-slash'" @click="showConfirmPassword = !showConfirmPassword" />
                    <InputText v-model="confirm_password" :type="showConfirmPassword ? 'text' : 'password'" class="w-full" />
                  </div>
                  <div class="flex justify-start">
                    <Button label="Change Password" class="p-button-warning" @click="changePassword" />
                  </div>
                </div>
              </div>
            </div>

            <!-- Dialog for success/error messages -->
            <Dialog v-model:visible="showDialog" modal header="Profile Update" :closable="false">
              <div>{{ dialogMessage }}</div>
              <div class="flex justify-end mt-4">
                <Button label="OK" @click="showDialog = false" autofocus />
              </div>
            </Dialog>
            <Dialog v-model:visible="showPasswordDialog" modal header="Password Change" :closable="false">
              <div>{{ passwordDialogMessage }}</div>
              <div class="flex justify-end mt-4">
                <Button label="OK" @click="() => {
                  showPasswordDialog = false;
                  if (passwordDialogMessage === 'Password updated. Please login again.') {
                    router.push({ name: 'login' });
                  }
                }" autofocus />
              </div>
            </Dialog>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.p-input-icon-right > .p-inputtext {
  width: 100%;
}
.p-input-icon-right > i {
  cursor: pointer;
}
.p-invalid {
  border-color: #f87171 !important;
}
.text-red-500 {
  color: #ef4444;
}
</style>