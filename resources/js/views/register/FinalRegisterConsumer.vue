<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter, useRoute } from 'vue-router';
import Dialog from 'primevue/dialog';
import { useToast } from 'primevue/usetoast';
import TermsAndConditionsContent from '@/components/TermsAndConditionsContent.vue'; // ADDED

const router = useRouter();
const route = useRoute();

const form = ref({ delivery_address: '' });
const errors = ref([]);
const successMessage = ref('');

// CHANGED: decouple acceptance from visibility
const showTerms = ref(true);
const termsAccepted = ref(false);

const submitting = ref(false);
const toast = useToast();

const submitConsumer = async () => {
  errors.value = [];
  successMessage.value = '';

  // CHANGED: gate on acceptance, not dialog visibility
  if (!termsAccepted.value) {
    errors.value = ['Please read and accept the Terms and Conditions to continue.'];
    showTerms.value = true;
    return;
  }

  // Load staged registration
  const staged = localStorage.getItem('pendingRegistration');
  if (!staged) {
    errors.value = ['Registration data not found. Please start again.'];
    return;
  }
  const registration = JSON.parse(staged);

  submitting.value = true;
  try {
    const payload = {
      accepted_terms: true,
      delivery_address: form.value.delivery_address,
      registration
    };
    const res = await axios.post('https://mushroom.on-forge.com/api/final-register-consumer', payload);
    successMessage.value = res.data.message;
    // Save token if provided
    const token = res.data?.data?.token;
    // CHANGED: Check both user_id and id to be safe
    const userId = res.data?.data?.user_id || res.data?.data?.id;
    const role = res.data?.data?.role;
    if (token) localStorage.setItem('token', token);
    if (userId) localStorage.setItem('user_id', userId);
    if (role && userId) localStorage.setItem('user', JSON.stringify({ id: userId, role }));

    toast.add({ severity: 'success', summary: 'Registered', detail: 'Registration complete. Redirecting...' });
    // Clear staged data
    localStorage.removeItem('pendingRegistration');
    setTimeout(() => router.push({ name: 'preorder' }), 900);
  } catch (err) {
    if (err.response?.status === 422) {
      errors.value = Object.values(err.response.data.errors || {}).flat();
    } else {
      errors.value = [err.response?.data?.message || 'An error occurred.'];
    }
  } finally {
    submitting.value = false;
  }
};

const acceptTerms = () => {
  termsAccepted.value = true; // ADDED
  showTerms.value = false;
};

const declineTerms = () => {
  // Do not register – just clear staged data and return to initial register
  localStorage.removeItem('pendingRegistration');
  localStorage.removeItem('token');
  router.push({ name: 'register' });
};

const goBack = () => {
  if (window.history.length > 1) router.back();
  else router.push({ name: 'final-register' });
};

// Prefill from query if available
if (route.query?.address) {
  form.value.delivery_address = String(route.query.address);
}
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen">
    <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33,150,243,0) 30%)">
      <div class="w-full bg-surface-0 dark:bg-surface-900 py-16 px-8 sm:px-20" style="border-radius: 53px; max-width: 540px">
        <!-- Back -->
        <div class="mb-3">
          <Button label="Back" icon="pi pi-arrow-left" text @click="goBack" />
        </div>

        <div class="text-center mb-8">
          <h2>🍄</h2>
          <div class="text-surface-900 dark:text-surface-0 text-2xl font-medium mb-2">Complete Consumer Registration</div>
          <span class="text-muted-color">Provide your delivery address to finish setup</span>
        </div>

        <div>
          <Dialog header="Mushketplace Terms and Conditions" v-model:visible="showTerms" :closable="false" :modal="true" style="width: 60rem">
            <TermsAndConditionsContent />
            <template #footer>
              <div class="flex justify-end gap-3">
                <Button label="Decline" class="p-button-secondary" @click="declineTerms" />
                <!-- <Button
                  label="View Full Page"
                  class="p-button-secondary"
                  @click="router.push({ name: 'consumerTerms' })"
                /> -->
                <Button label="Accept and Continue" class="p-button-primary" @click="acceptTerms" />
              </div>
            </template>
          </Dialog>

          <!-- ADDED: allow consumer to re-open terms anytime without affecting submission -->
          <div class="mb-2">
            <Button label="View Terms and Conditions" link @click="showTerms = true" />
          </div>

          <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Delivery Address <span class="text-red-500">*</span></label>
          <InputText v-model="form.delivery_address" class="w-full mb-6" required />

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
    <Dialog v-model:visible="submitting" modal :closable="false" header="Processing">
      <div class="flex justify-center p-6">
        <!-- REPLACED: spinner -> global loading GIF -->
        <img src="/images/loadingMush.gif" alt="Loading..." style="width:200px;height:200px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.mb-6 { margin-bottom: 1.5rem; }
</style>
