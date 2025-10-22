<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter } from 'vue-router';

const router = useRouter();

const form = ref({ vehicle_type: '', vehicle_model: '', vehicle_color: '', license_no: '', ref_code: '' });
const errors = ref([]);
const successMessage = ref('');

const submitRider = async () => {
  errors.value = [];
  successMessage.value = '';

  if (!form.value.ref_code || form.value.ref_code.trim() === '') {
    errors.value = ['Referral code is required. Please enter the referral code provided by the admin.'];
    return;
  }

  try {
    const token = localStorage.getItem('token');
    const res = await axios.post('http://127.0.0.1:8000/api/final-register-rider', form.value, { headers: { Authorization: `Bearer ${token}` } });
    successMessage.value = res.data.message;
    setTimeout(() => router.push({ name: 'rider-dashboard' }), 900);
  } catch (err) {
    if (err.response?.status === 401) {
      errors.value = ['You are not authenticated. Please register again.'];
    } else if (err.response?.status === 422) {
      errors.value = Object.values(err.response.data.errors).flat();
    } else {
      errors.value = [err.response?.data?.message || 'An error occurred.'];
    }
  }
};
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen">
    <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33,150,243,0) 30%)">
      <div class="w-full bg-surface-0 dark:bg-surface-900 py-12 px-8 sm:px-20" style="border-radius: 53px; max-width: 540px">
        <div class="text-center mb-6">
          <h2>🍄</h2>
          <div class="text-surface-900 dark:text-surface-0 text-2xl font-medium mb-2">Complete Rider Registration</div>
          <span class="text-muted-color">Provide vehicle details and referral code</span>
        </div>

        <div class="space-y-4">
          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Type</label>
            <InputText v-model="form.vehicle_type" class="w-full" />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Model</label>
            <InputText v-model="form.vehicle_model" class="w-full" />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Color</label>
            <InputText v-model="form.vehicle_color" class="w-full" />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">License Number</label>
            <InputText v-model="form.license_no" class="w-full" />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Referral Code</label>
            <InputText v-model="form.ref_code" class="w-full" />
          </div>

          <Button label="Complete Registration" class="w-full" @click="submitRider" />

          <div v-if="errors.length" class="text-red-600 mt-4">
            <ul>
              <li v-for="(e, i) in errors" :key="i">{{ e }}</li>
            </ul>
          </div>

          <div v-if="successMessage" class="text-green-600 mt-4">{{ successMessage }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.space-y-4 > div { margin-bottom: 1rem; }
</style>
