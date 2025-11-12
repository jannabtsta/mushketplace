<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter, useRoute } from 'vue-router';
import Dialog from 'primevue/dialog';
import { useToast } from 'primevue/usetoast';

const router = useRouter();
const route = useRoute();

const form = ref({ delivery_address: '' });
const errors = ref([]);
const successMessage = ref('');
const showTerms = ref(true);
const toast = useToast();

const submitConsumer = async () => {
  errors.value = [];
  successMessage.value = '';

  try {
    const token = localStorage.getItem('token');
    const res = await axios.post('http://127.0.0.1:8000/api/final-register-consumer', { delivery_address: form.value.delivery_address, accepted_terms: true }, { headers: { Authorization: `Bearer ${token}` } });
    successMessage.value = res.data.message;
    toast.add({ severity: 'success', summary: 'Registered', detail: 'Registration complete. Redirecting...' });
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

const acceptTerms = () => {
  showTerms.value = false;
  // Do not auto-submit; allow user to review and edit address
};

const declineTerms = () => {
  // Call API to remove the incomplete account then redirect to register
  (async () => {
    try {
      const token = localStorage.getItem('token');
      if (token) {
        await axios.post('http://127.0.0.1:8000/api/auth/decline-terms', {}, { headers: { Authorization: `Bearer ${token}` } });
      }
    } catch (e) {
      // ignore errors; we'll redirect anyway
    } finally {
      localStorage.removeItem('token');
      router.push({ name: 'register' });
    }
  })();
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
            <div style="max-height:60vh; overflow:auto; white-space:pre-line;">
              <h3>1. Introduction</h3>
              <p>These Terms and Conditions ("Terms") govern your use of the Mushketplace website ("the Platform"), operated by TGFM Farm ("Admin," "we," "us," or "our"). By accessing, browsing, or using the Platform or purchasing a product, you agree to be bound by these Terms and our Privacy Policy.</p>
              <h3>2. User Accounts and Responsibilities</h3>
              <p><strong>Account Security:</strong> You are responsible for maintaining the confidentiality of your account login information and for all activities that occur under your account. You agree to notify us immediately of any unauthorized use of your account.</p>
              <p><strong>Prohibited Use:</strong> You agree not to use the Platform for any unlawful purpose or in any way that interrupts, damages, or impairs the service.</p>
              <h3>3. Data Security and Privacy</h3>
              <p>Mushketplace and TGFM Farm are committed to ensuring the security and protection of the personal and transactional data we gather. We employ commercially reasonable technical and organizational measures to safeguard your information against unauthorized access, disclosure, alteration, and destruction.</p>
              <h3>4. Order, Delivery, and Cancellation Policy</h3>
              <p><strong>Order Acceptance:</strong> All orders placed through the Platform are subject to acceptance by TGFM Farm. We reserve the right to refuse or cancel any order at our discretion.</p>
              <p><strong>Customer Cancellation Policy and Time Limit:</strong> A Customer may cancel an order only within a ten (10) minute window immediately following the successful placement of the order on the Platform. After this 10-minute period has elapsed, the order will be considered confirmed and processing will begin, making cancellation unavailable.</p>
              <p><strong>Firm Cancellation Policy on Delivery Day:</strong> To ensure the integrity of the delivery logistics, an order may NOT be cancelled by the Customer on the day the order is scheduled for or dispatched for delivery. Any cancellation request must be submitted and confirmed prior to the designated delivery date.</p>
              <h3>5. Returns, Refunds, and Disputes</h3>
              <p><strong>Refund Eligibility:</strong> Refunds are subject to the mutual agreement between the Customer and the Platform's administration (TGFM Farm).</p>
              <p><strong>Refund Dispute Resolution via Chat:</strong> To initiate a refund request, the Customer must utilize the Platform's designated internal chat box system. This chat box is the exclusive medium for submitting evidence, discussing the issue, and negotiating a resolution.</p>
              <h3>6. Limitation of Liability and Disclaimer</h3>
              <p>To the maximum extent permitted by law, TGFM Farm shall not be liable for any direct, indirect, incidental, special, or consequential damages resulting from the use or inability to use the Platform or products purchased.</p>
            </div>
            <template #footer>
              <div class="flex justify-end gap-3">
                <Button label="Decline" class="p-button-secondary" @click="declineTerms" />
                <Button label="Accept and Continue" class="p-button-primary" @click="acceptTerms" />
              </div>
            </template>
          </Dialog>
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
