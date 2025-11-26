<script setup>
import { ref } from 'vue';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import request from '@/utils/request';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/useAuthStore.js';

const props = defineProps({
  forcePasswordChange: { type: Boolean, default: false },
  redirectOnSuccess: { type: Boolean, default: true }
});

const emit = defineEmits(['password-changed']);

const current_password = ref('');
const password = ref('');
const password_confirmation = ref('');
const changingPassword = ref(false);

const router = useRouter();
const authStore = useAuthStore();

async function changePassword() {
  if (changingPassword.value) return;

  // client-side validations
  if (!current_password.value) { alert('Current password is required.'); return; }
  if (!password.value || password.value.length < 8) { alert('New password must be at least 8 characters.'); return; }
  if (password.value !== password_confirmation.value) { alert('Password confirmation does not match.'); return; }
  if (current_password.value === password.value) { alert('New password cannot be the same as the current password.'); return; }

  const payload = {
    current_password: current_password.value,
    password: password.value,
    password_confirmation: password_confirmation.value
  };

  changingPassword.value = true;
  try {
    const resp = await request.post('/user/change-password', payload);
    alert(resp?.data?.message || 'Password changed successfully.');

    // Emit event back to parent to let it decide next steps (logout/refresh)
    emit('password-changed');

    // Optionally redirect to login if parent didn't handle it
    if (props.redirectOnSuccess) {
      try {
        localStorage.removeItem('token');
        localStorage.removeItem('user');
        localStorage.removeItem('force_password_change');
        if (typeof authStore.logout === 'function') authStore.logout();
      } catch (e) {}
      router.push({ name: 'login' });
    }
  } catch (err) {
    console.error('Change password error', err);
    if (err?.response?.data?.errors) {
      const first = Object.values(err.response.data.errors)[0][0];
      alert(first || 'Failed to change password');
    } else if (err?.response?.data?.message) {
      alert(err.response.data.message || 'Failed to change password');
    } else {
      alert('Failed to change password');
    }
  } finally {
    changingPassword.value = false;
  }
}
</script>

<template>
  <div class="card mb-6 w-full max-w-sm">
    <label class="block mb-2">Current Password</label>
    <InputText v-model="current_password" type="password" class="w-full mb-3" />
    <label class="block mb-2">New Password</label>
    <InputText v-model="password" type="password" class="w-full mb-3" />
    <label class="block mb-2">Confirm New Password</label>
    <InputText v-model="password_confirmation" type="password" class="w-full mb-3" />
    <div class="flex justify-end">
      <Button label="Change Password" class="p-button-warning" :disabled="changingPassword" @click="changePassword" />
    </div>
  </div>
</template>

<style scoped>
/* keep small local styling if needed */
</style>