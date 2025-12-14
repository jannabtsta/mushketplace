<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import InputText from 'primevue/inputtext';
import Button from 'primevue/button';
import { useRouter, useRoute } from 'vue-router';
import Dialog from 'primevue/dialog';
import { useToast } from 'primevue/usetoast';
import Select from 'primevue/select';
import ProgressSpinner from 'primevue/progressspinner';

const router = useRouter();
const route = useRoute();

const form = ref({ vehicle_type: '', vehicle_model: '', vehicle_color: '', vehicle_capacity_kilo: '', license_no: '', ref_code: '' });
const errors = ref([]);
const successMessage = ref('');
const showTerms = ref(true);
const toast = useToast();
const submitting = ref(false);

// NEW: vehicle type options
const vehicleTypes = [
  { label: 'Motorcycle', value: 'motorcycle' },
  { label: 'Sedan', value: 'sedan' },
  { label: 'SUV', value: 'suv' },
  { label: 'Van', value: 'van' },
 
];

// NEW: common vehicle colors
const vehicleColors = [
  { label: 'Black', value: 'Black' },
  { label: 'White', value: 'White' },
  { label: 'Silver', value: 'Silver' },
  { label: 'Gray', value: 'Gray' },
  { label: 'Blue', value: 'Blue' },
  { label: 'Red', value: 'Red' },
  { label: 'Green', value: 'Green' },
  { label: 'Yellow', value: 'Yellow' },
  { label: 'Brown', value: 'Brown' },
  { label: 'Orange', value: 'Orange' },
  { label: 'Beige', value: 'Beige' }
];

// NEW: fixed capacity per vehicle type (kg)
const capacityMap = {
  motorcycle: 10, // CHANGED: Motorcycle capacity set to 10kg
  sedan: 100,
  suv: 250,
  suv: 400,
  
};

// NEW: license plate formatting/validation
const isMoto = computed(() => ['motorcycle'].includes(String(form.value.vehicle_type || '').toLowerCase()));
const plateMaxLen = computed(() => (isMoto.value ? 6 : 8)); // 123ABC (6) vs "ABC 1234" (8 incl. space)
const platePlaceholder = computed(() => (isMoto.value ? '123ABC' : 'ABC 1234'));

const onLicenseInput = (e) => {
  const raw = String(e.target.value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  if (isMoto.value) {
    // 3 numbers + 3 letters (no space)
    const digits = raw.replace(/[^0-9]/g, '').slice(0, 3);
    const letters = raw.replace(/[^A-Z]/g, '').slice(0, 3);
    form.value.license_no = (digits + letters).slice(0, 6);
  } else {
    // 3 letters + space + 4 numbers
    const letters = raw.replace(/[^A-Z]/g, '').slice(0, 3);
    const numbers = raw.replace(/[^0-9]/g, '').slice(0, 4);
    form.value.license_no = (letters + (letters.length === 3 ? ' ' : '') + numbers).slice(0, 8);
  }
};

// Reset license when type changes so user sees correct format/length
watch(() => form.value.vehicle_type, () => {
  form.value.license_no = '';
  // NEW: auto-fill capacity per type
  const key = String(form.value.vehicle_type || '').toLowerCase();
  const cap = capacityMap[key];
  form.value.vehicle_capacity_kilo = cap != null ? String(cap) : '';
});

// NEW: live plate validity and error helpers
const plateTouched = ref(false);
const licenseRegexMoto = /^[0-9]{3}[A-Z]{3}$/;     // 123ABC
const licenseRegexCar = /^[A-Z]{3}\s[0-9]{4}$/;    // ABC 1234
const plateValidFlag = computed(() => {
  const v = String(form.value.license_no || '').toUpperCase();
  return isMoto.value ? licenseRegexMoto.test(v) : licenseRegexCar.test(v);
});
const plateError = computed(() => {
  if (!form.value.license_no) return '';
  return plateValidFlag.value ? '' : (isMoto.value
    ? 'Use 3 numbers then 3 letters (e.g., 123ABC).'
    : 'Use 3 letters, space, then 4 numbers (e.g., ABC 1234).'
  );
});
// mark license field as touched when user starts typing
watch(() => form.value.license_no, () => { plateTouched.value = true; });

// Update submit-time validator to use the same computed flag
const plateValid = () => plateValidFlag.value;

// Prefill referral from query or localStorage
const prefRef = String(route.query?.ref || localStorage.getItem('pendingReferralCode') || '');
if (prefRef) {
  form.value.ref_code = prefRef;
}

const submitRider = async () => {
  errors.value = [];
  successMessage.value = '';

  if (showTerms.value) {
    errors.value = ['Please read and accept the Terms and Conditions to continue.'];
    return;
  }
  if (!form.value.ref_code || form.value.ref_code.trim() === '') {
    errors.value = ['Referral code is required. Please enter the referral code provided by the admin.'];
    return;
  }
  // NEW: license format validation
  if (!plateValid()) {
    errors.value = [isMoto.value
      ? 'Invalid license plate. For motorcycle use 3 numbers then 3 letters (e.g., 123ABC).'
      : 'Invalid license plate. For other vehicles use 3 letters, space, then 4 numbers (e.g., ABC 1234).'
    ];
    return;
  }

  const staged = localStorage.getItem('pendingRegistration');
  if (!staged) {
    errors.value = ['Registration data not found. Please start again.'];
    return;
  }
  const registration = JSON.parse(staged);

  try {
    submitting.value = true;
    const payload = {
      accepted_terms: true,
      registration,
      vehicle_type: form.value.vehicle_type,
      vehicle_model: form.value.vehicle_model,
      vehicle_color: form.value.vehicle_color,
      vehicle_capacity_kilo: form.value.vehicle_capacity_kilo,
      license_no: form.value.license_no,
      ref_code: form.value.ref_code.trim() // Ensure trimmed code is sent
    };
    
    console.log('Submitting rider with ref_code:', payload.ref_code); // Debug log
    
    const res = await axios.post('https://mushroom.on-forge.com/api/final-register-rider', payload);
    successMessage.value = res.data.message;

    const token = res.data?.data?.token;
    // CHANGED: Check both user_id and id to be safe
    const userId = res.data?.data?.user_id || res.data?.data?.id;
    const role = res.data?.data?.role;
    if (token) localStorage.setItem('token', token);
    if (userId) localStorage.setItem('user_id', userId);
    if (role && userId) localStorage.setItem('user', JSON.stringify({ id: userId, role }));

    // Clear staged data
    localStorage.removeItem('pendingRegistration');
    // NEW: clear staged referral code
    localStorage.removeItem('pendingReferralCode');
    
    toast.add({ severity: 'success', summary: 'Success', detail: 'Rider registration completed!', life: 3000 });
    
    setTimeout(() => router.push({ name: 'riderActiveOrders' }), 900);
  } catch (err) {
    console.error('Registration error:', err); // Debug log
    if (err.response?.status === 422) {
      errors.value = Object.values(err.response.data.errors || {}).flat();
    } else {
      errors.value = [err.response?.data?.message || 'An error occurred.'];
    }
  } finally {
    submitting.value = false;
  }
};

const acceptTerms = () => { showTerms.value = false; };
const declineTerms = () => {
  localStorage.removeItem('pendingRegistration');
  localStorage.removeItem('token');
  router.push({ name: 'register' });
};

const goBack = () => {
  if (window.history.length > 1) router.back();
  else router.push({ name: 'final-register' });
};

// NEW: title-case helper and input handler
const toTitleCase = (str) =>
  String(str || '')
    .toLowerCase()
    .replace(/\b[a-z]/g, (c) => c.toUpperCase());

const onTitleCaseInput = (key) => (e) => {
  form.value[key] = toTitleCase(e.target.value);
};

// NEW: realtime capitalization via watcher (handles paste/programmatic updates)
watch(() => form.value.vehicle_model, (v) => {
  const t = toTitleCase(v);
  if (v !== t) form.value.vehicle_model = t;
});
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen">
    <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33,150,243,0) 30%)">
      <div class="w-full bg-surface-0 dark:bg-surface-900 py-12 px-8 sm:px-20" style="border-radius: 53px; max-width: 540px">
        <!-- Back -->
        <div class="mb-3">
          <Button label="Back" icon="pi pi-arrow-left" text @click="goBack" />
        </div>

        <div class="text-center mb-6">
          <h2>🍄</h2>
          <div class="text-surface-900 dark:text-surface-0 text-2xl font-medium mb-2">Complete Rider Registration</div>
          <span class="text-muted-color">Provide vehicle details and referral code</span>
        </div>

        <div class="space-y-4">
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
          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Type <span class="text-red-500">*</span></label>
            <Select
              v-model="form.vehicle_type"
              :options="vehicleTypes"
              optionLabel="label"
              optionValue="value"
              placeholder="Select Vehicle Type"
              class="w-full"
              required
            />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Model <span class="text-red-500">*</span></label>
            <InputText
              v-model="form.vehicle_model"
              class="w-full"
              required
              @input="onTitleCaseInput('vehicle_model')"
            />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Vehicle Color <span class="text-red-500">*</span></label>
            <!-- CHANGED: use Select for common colors -->
            <Select
              v-model="form.vehicle_color"
              :options="vehicleColors"
              optionLabel="label"
              optionValue="value"
              placeholder="Select Vehicle Color"
              class="w-full"
              required
            />
          </div>

          <!-- CHANGED: Vehicle Capacity auto-filled and read-only -->
          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">
              Vehicle Capacity (kg) <span class="text-red-500">*</span>
              <span class="block text-xs text-gray-500">Auto-set based on Vehicle Type</span>
            </label>
            <InputText
              v-model="form.vehicle_capacity_kilo"
              type="number"
              min="0"
              step="0.001"
              inputmode="decimal"
              :readonly="true"
              class="w-full"
              placeholder="Auto"
            />
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Plate Number <span class="text-red-500">*</span></label>
            <InputText
              v-model="form.license_no"
              :placeholder="platePlaceholder"
              :maxlength="plateMaxLen"
              @input="onLicenseInput"
              class="w-full"
              :class="{ 'p-invalid': plateTouched && form.license_no && !plateValidFlag }"
            />
            <!-- NEW: live helper text -->
            <small v-if="plateTouched && plateError" class="text-red-600">{{ plateError }}</small>
            <small v-else-if="plateTouched && form.license_no && plateValidFlag" class="text-green-600">Format looks good.</small>
          </div>

          <div>
            <label class="block text-surface-900 dark:text-surface-0 text-lg font-medium mb-2">Rider Code <span class="text-red-500">*</span></label>
            <InputText v-model="form.ref_code" class="w-full" :readonly="true" required />
          </div>

          <Button
            label="Complete Registration"
            class="w-full"
            :disabled="!plateValidFlag || showTerms"
            @click="submitRider"
          />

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
        <ProgressSpinner strokeWidth="4" style="width:50px;height:50px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.space-y-4 > div { margin-bottom: 1rem; }
</style>
