<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter } from 'vue-router';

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
  business_name: '',
  business_address: '',
  business_contact_no: ''
});

// Password change
const current_password = ref('');
const new_password = ref('');
const confirm_password = ref('');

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

    form.value = {
      userId: u.id,
      email: u.email || '',
      first_name: u.first_name || '',
      middle_name: u.middle_name || '',
      last_name: u.last_name || '',
      role: u.role || '',
      contact_no: u.contact_no || u.contact_number || '',
      // CHANGED: store only street in the Address field to avoid re-appending parts
      address: cleanStreet(u.address || '', u.barangay || '', u.municipality || '', u.province || ''),
      barangay: u.barangay || '',
      municipality: u.municipality || '',
      province: u.province || '',
      birth_day: u.birth_day || '',
      business_name: u.business_name || '',
      business_address: u.business_address || '',
      business_contact_no: u.business_contact_no || ''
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

async function saveProfile() {
  if (!form.value.userId) return;

  const norm = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();

  const payload = {
    first_name: norm(form.value.first_name),
    middle_name: norm(form.value.middle_name),
    last_name: norm(form.value.last_name),
    contact_no: norm(form.value.contact_no),
    address: norm(form.value.address),        // street only; backend will combine
    barangay: norm(form.value.barangay),
    municipality: norm(form.value.municipality),
    province: norm(form.value.province),
    birth_day: form.value.birth_day || ''
  };

  try {
    setAuthHeader();
    await axios.put(`http://127.0.0.1:8000/api/users/${form.value.userId}`, payload);
    await loadUser();
    alert('Profile updated successfully');
  } catch (err) {
    console.error('Error updating profile', err);
    alert(err.response?.data?.errors ? 'Validation failed. Check inputs.' : 'Failed to update profile.');
  }
}

async function changePassword() {
  if (!new_password.value || new_password.value !== confirm_password.value) {
    alert('Passwords do not match.');
    return;
  }
  try {
    setAuthHeader();
    const res = await axios.post('/api/profile/change-password', {
      current_password: current_password.value,
      password: new_password.value,
      password_confirmation: confirm_password.value
    });
    if (res.status === 200) {
      localStorage.removeItem('force_password_change');
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      delete axios.defaults.headers.common['Authorization'];
      alert('Password updated. Please login again.');
      router.push({ name: 'login' });
    } else {
      alert(res.data?.message || 'Failed to change password.');
    }
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to change password.');
  }
}

onMounted(loadUser);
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
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">First Name</label>
                <InputText v-model="form.first_name" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Middle Name</label>
                <InputText v-model="form.middle_name" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Last Name</label>
                <InputText v-model="form.last_name" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Email</label>
                <InputText v-model="form.email" type="email" class="w-full mb-4" :readonly="true" />

                <label class="block text-xl font-medium mb-2">Contact Number</label>
                <InputText v-model="form.contact_no" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Address</label>
                <InputText v-model="form.address" class="w-full mb-4" />

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                  <div>
                    <label class="block text-xl font-medium mb-2">Barangay</label>
                    <InputText v-model="form.barangay" class="w-full" />
                  </div>
                  <div>
                    <label class="block text-xl font-medium mb-2">Municipality</label>
                    <InputText v-model="form.municipality" class="w-full" />
                  </div>
                  <div>
                    <label class="block text-xl font-medium mb-2">Province</label>
                    <InputText v-model="form.province" class="w-full" />
                  </div>
                </div>

                <label class="block text-xl font-medium mb-2 mt-4">Birth Day</label>
                <InputText v-model="form.birth_day" type="date" class="w-full mb-6" />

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

                <label class="block text-xl font-medium mb-2">Business Name</label>
                <InputText v-model="form.business_name" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Business Address</label>
                <InputText v-model="form.business_address" class="w-full mb-4" />

                <label class="block text-xl font-medium mb-2">Business Contact No.</label>
                <InputText v-model="form.business_contact_no" class="w-full mb-6" />

                <!-- Force password change banner -->
                <div v-if="forcePasswordChange" class="mt-2 p-4 bg-yellow-100 border border-yellow-300 rounded">
                  <div class="text-sm font-semibold">Password reset required</div>
                  <div class="text-xs text-gray-700 mt-1">You are using a temporary password sent via email. Please update your password below.</div>
                </div>

                <!-- Change Password -->
                <div class="mt-6">
                  <h3 class="text-lg font-semibold mb-4">Change Password</h3>
                  <label class="block mb-2">Current Password</label>
                  <InputText v-model="current_password" type="password" class="w-full mb-3" />
                  <label class="block mb-2">New Password</label>
                  <InputText v-model="new_password" type="password" class="w-full mb-3" />
                  <label class="block mb-2">Confirm New Password</label>
                  <InputText v-model="confirm_password" type="password" class="w-full mb-4" />
                  <div class="flex justify-start">
                    <Button label="Change Password" class="p-button-warning" @click="changePassword" />
                  </div>
                </div>
              </div>
            </div>
            <!-- ...existing code... -->
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* ...existing code... */
</style>