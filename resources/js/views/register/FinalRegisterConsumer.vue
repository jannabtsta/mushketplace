<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter } from 'vue-router';

const router = useRouter();

const form = ref({ delivery_address: '' });
const errors = ref([]);
const successMessage = ref('');

const submitConsumer = async () => {
  errors.value = [];
  successMessage.value = '';

  try {
    const token = localStorage.getItem('token');
    const res = await axios.post('http://127.0.0.1:8000/api/final-register-consumer', { delivery_address: form.value.delivery_address }, { headers: { Authorization: `Bearer ${token}` } });
    successMessage.value = res.data.message;
    setTimeout(() => router.push({ name: 'preorder' }), 900);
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
      <div class="w-full bg-surface-0 dark:bg-surface-900 py-16 px-8 sm:px-20" style="border-radius: 53px; max-width: 540px">
        <div class="text-center mb-8">
          <h2>🍄</h2>
          <div class="text-surface-900 dark:text-surface-0 text-2xl font-medium mb-2">Complete Consumer Registration</div>
          <span class="text-muted-color">Provide your delivery address to finish setup</span>
        </div>

        <div>
          <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Delivery Address</label>
          <InputText v-model="form.delivery_address" class="w-full mb-6" />

          <Button label="Complete Registration" class="w-full" @click="submitConsumer" />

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
.mb-6 { margin-bottom: 1.5rem; }
</style>
