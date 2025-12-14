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
const submitting = ref(false);
const toast = useToast();

const submitConsumer = async () => {
  errors.value = [];
  successMessage.value = '';

  // Ensure Terms accepted (dialog closed via Accept)
  if (showTerms.value) {
    errors.value = ['Please read and accept the Terms and Conditions to continue.'];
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
    const res = await axios.post('http://127.0.0.1:8000/api/final-register-consumer', payload);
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
            <div style="max-height:60vh; overflow:auto; white-space:pre-line;">
              <h3>1. Introduction</h3>
              <h4>1.1 The Agreement</h4>
              <p>These Terms and Conditions ("Terms") govern your use of the Mushketplace website ("the Platform"), operated by TGFM Farm ("Admin," "we," "us," or "our"). By accessing, browsing, or using the Platform or purchasing a product, you agree to be bound by these Terms and our Privacy Policy.</p>
              <h4>1.2 Legal Notice</h4>
              <p>You should read these Terms carefully before using the Platform. If you do not agree with any part of these Terms, you must not use the Platform or place an order.</p>

              <h3>2. User Accounts and Responsibilities</h3>
              <h4>2.1 Account Security</h4>
              <p>You are responsible for maintaining the confidentiality of your account login information and for all activities that occur under your account. You agree to notify us immediately of any unauthorized use of your account.</p>
              <h4>2.2 Prohibited Use</h4>
              <p>You agree not to use the Platform for any unlawful purpose or in any way that interrupts, damages, or impairs the service.</p>

              <h3>3. Data Security and Privacy</h3>
              <h4>3.1 Information Security</h4>
              <p>Mushketplace and TGFM Farm are committed to ensuring the security and protection of the personal and transactional data we gather. We employ commercially reasonable technical and organizational measures to safeguard your information against unauthorized access, disclosure, alteration, and destruction.</p>
              <h4>3.2 Use of Data</h4>
              <p>The information we collect will be used solely for processing your orders, facilitating delivery, providing customer support, and improving the Platform. For full details on how we collect, use, and protect your data, please refer to our separate Privacy Policy.</p>

              <h3>4. Order, Delivery, and Cancellation Policy</h3>
              <h4>4.1 Order Acceptance</h4>
              <p>All orders placed through the Platform are subject to acceptance by TGFM Farm. We reserve the right to refuse or cancel any order at our discretion.</p>
              <h4>4.2 Customer Cancellation Policy and Time Limit</h4>
              <p>A Customer may cancel an order only within a ten (10) minute window immediately following the successful placement of the order on the Platform. After this 10-minute period has elapsed, the order will be considered confirmed and processing will begin, making cancellation unavailable.</p>
              <h4>4.3 Firm Cancellation Policy on Delivery Day</h4>
              <p>To ensure the integrity of the delivery logistics, an order may NOT be cancelled by the Customer on the day the order is scheduled for or dispatched for delivery. Any cancellation request must be submitted and confirmed prior to the designated delivery date. Attempted cancellations on the day of delivery will be rejected, and the Customer will be charged for the order.</p>
              <h4>4.4 Delivery Rider Issues and Administration Handling</h4>
              <p>If a problem arises with the delivery, including, but not limited to, the assigned delivery rider's inability to complete the delivery task, the issue will be escalated to and exclusively managed by the Platform's administration, TGFM Farm. The Customer agrees that the Admin (TGFM Farm) will determine the appropriate resolution, which may include re-assigning the task, rescheduling the delivery, or other necessary steps, and the Admin's decision is final in resolving the logistics failure.</p>
              <h5>4.5 Failed Delivery and Quality Fee Investigation</h5>
              <p>In the event of a failed delivery attempt, TGFM Farm (Admin) will first conduct an internal investigation to determine the cause of the failure. This process involves reviewing delivery logs and rider reports. A Quality Fee penalty will only be charged to the Customer if and after the investigation concludes that the failure was due to factors attributable to the Customer (such as unavailability at the address, refusal to accept, or incorrect details). If the investigation determines that the Customer was not at fault, no penalty will be imposed.</p>

              <h3>5. Returns, Refunds, and Disputes</h3>
              <h4>5.1 Refund Eligibility</h4>
              <p>Refunds are subject to the mutual agreement between the Customer and the Platform's administration (TGFM Farm). Eligibility for a refund typically relates to product defects, damage upon receipt, or failure to deliver (where not caused by the Customer).</p>
              <h4>5.2 Refund Dispute Resolution via Chat</h4>
              <p><strong>Initiation via Button:</strong> To initiate a refund request, the Customer must utilize the 'Request Refund' button designated on the Platform. This action triggers the submission process.</p>
              <p><strong>Evidence and Problem Submission:</strong> The 'Request Refund' button must be utilized for submitting evidence (such as photos of defects or damage) and a detailed description of the problem to get the admin's approval for the refund.</p>
              <p><strong>Communication via Chat:</strong> Following the submission, the Platform's designated internal chatbox system is the exclusive medium used for all subsequent communication. The chatbox serves as a reference point for both the user and the admin to communicate regarding the submitted evidence, discuss the issue, negotiate a resolution, and document the final decision.</p>
              <p><strong>Final Approval:</strong> The final decision on the grant or denial of a refund, as well as the amount, will be mutually decided and documented through this chat communication between the Customer and the TGFM Farm Admin.</p>

              <h3>6. Limitation of Liability and Disclaimer</h3>
              <h4>6.1 Limitation of Liability</h4>
              <p>To the maximum extent permitted by law, TGFM Farm shall not be liable for any direct, indirect, incidental, special, or consequential damages resulting from the use or inability to use the Platform or products purchased, even if TGFM Farm has been advised of the possibility of such damages.</p>
              <h4>6.2 Product Information</h4>
              <p>We attempt to be as accurate as possible with product descriptions. However, we do not warrant that product descriptions or other content on the Platform is accurate, complete, reliable, current, or error-free.</p>
            </div>
            <template #footer>
              <div class="flex justify-end gap-3">
                <Button label="Decline" class="p-button-secondary" @click="declineTerms" />
                <Button label="Accept and Continue" class="p-button-primary" @click="acceptTerms" />
              </div>
            </template>
          </Dialog>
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
