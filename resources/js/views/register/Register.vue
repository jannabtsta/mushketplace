<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'
import FloatingConfigurator from '@/components/FloatingConfigurator.vue'
import InputText from 'primevue/inputtext'
import InputOtp from 'primevue/inputotp';
import Button from 'primevue/button'
import Select from 'primevue/select';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const email = ref('');
const otp = ref('');
const otpSent = ref(false);
const verified = ref(false);
const message = ref('');
const role = ref(null);
const referral = ref('');
const referralVerified = ref(false);
const verifyingReferral = ref(false);

// Role options
const roleOptions = [
  { label: 'Consumer', value: 'consumer' },
  { label: 'Rider', value: 'rider' }
];

const router = useRouter()

const otpLoading = ref(false);

// NEW: helper to check referral availability (public endpoint)
const checkReferralAvailable = async (code) => {
  const c = String(code || '').trim();
  if (!c) return { ok: false, msg: 'Please enter your referral code.' };
  try {
    const res = await axios.get(`https://mushroom.on-forge.com/api/rider-referrals/check`, { params: { code: c } });
    const available = !!res.data?.available;
    return available ? { ok: true } : { ok: false, msg: 'Referral code is invalid or already used.' };
  } catch (e) {
    return { ok: false, msg: e.response?.data?.message || 'Failed to verify referral code.' };
  }
};

// NEW: explicit verify action for rider code
const verifyReferral = async () => {
  referralVerified.value = false;
  message.value = '';
  verifyingReferral.value = true;
  try {
    const chk = await checkReferralAvailable(referral.value);
    if (!chk.ok) {
      message.value = chk.msg;
      return;
    }
    referralVerified.value = true;
    message.value = 'Referral code is valid and unused.';
  } finally {
    verifyingReferral.value = false;
  }
};

const sendOTP = async () => {
  message.value = '';
  if (!role.value) {
    message.value = 'Please choose Consumer or Rider first.';
    return;
  }
  // REQUIRE: referral verified for rider before email verification
  if (role.value === 'rider') {
    if (!referralVerified.value) {
      message.value = 'Please verify your rider code first.';
      return;
    }
  }

  const e = (email.value || '').trim().toLowerCase();
  if (!e) {
    message.value = 'Please enter your email.';
    return;
  }
  otpLoading.value = true;
  try {
    // 1) Pre-check email: availability + deliverability
    const check = await axios.post('https://mushroom.on-forge.com/api/check-email', { email: e })
    const ok = check.data?.success
    if (!ok) {
      message.value = check.data?.message || 'Email cannot be used.'
      return
    }
    message.value = 'Email looks good. Sending OTP...'

    // 2) Send OTP
    const res = await axios.post('https://mushroom.on-forge.com/api/send-otp', { email: e })
    message.value = res.data?.message || 'OTP sent successfully!'
    otpSent.value = true
  } catch (err) {
    message.value = err.response?.data?.message || 'Failed to send OTP'
  } finally {
    otpLoading.value = false;
  }
} 

const verifyOTP = async () => {
  try {
    const res = await axios.post('https://mushroom.on-forge.com/api/verify-otp', { email: email.value, otp: otp.value })
    message.value = res.data.message
    verified.value = true
  } catch (err) {
    message.value = 'Invalid OTP'
  }
}

const goToFinalRegistration = async () => {
  // REQUIRE: referral verified for rider before proceeding
  if (role.value === 'rider') {
    if (!referralVerified.value) {
      message.value = 'Please verify your rider code first.';
      return;
    }
    localStorage.setItem('pendingReferralCode', referral.value.trim());
  }
  router.push({ name: 'final-register', query: { email: email.value, role: role.value, ref: referral.value || '' } })
}

const goBack = () => {
  if (verified.value) {
    verified.value = false; // back to OTP step
    return;
  }
  if (otpSent.value) {
    otpSent.value = false; // back to email step
    otp.value = '';
    message.value = '';
    return;
  }
  if (window.history.length > 1) router.back();
  else router.push({ name: 'landing' });
};

// NEW: Computed property to determine if Send OTP should be disabled
const isSendOTPDisabled = () => {
  if (!role.value) return true;
  if (role.value === 'rider' && !referralVerified.value) return true;
  if (!email.value || !email.value.trim()) return true;
  return false;
};
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
    <div class="flex flex-row gap-12 items-start justify-center">
      <div class="flex flex-col items-center justify-center">
        <!-- Back -->
        <div class="w-full mb-3 flex justify-start">
          <Button label="Back" icon="pi pi-arrow-left" text @click="goBack" />
        </div>

        <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33,150,243,0) 30%)">
          <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
            <div class="text-center mb-8">
              <h2>🍄</h2>
              <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Welcome to Mushketplace!</div>
              <span class="text-muted-color font-medium">Verify your email to continue</span>
            </div>

            <div>
              <!-- NEW: Role selection before OTP -->
              <div class="mb-6">
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Account Type <span class="text-red-500">*</span></label>
                <Select v-model="role" :options="roleOptions" optionLabel="label" optionValue="value" placeholder="Select account type" class="w-full md:w-[30rem]" />
              </div>

              <!-- NEW: Referral required for rider -->
              <div v-if="role==='rider'" class="mb-6">
                <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Rider Code <span class="text-red-500">*</span></label>
                <div class="flex gap-2 items-center">
                  <InputText v-model="referral" placeholder="Enter rider code provided by admin" class="w-full md:w-[22rem]" />
                  <!-- NEW: Verify button -->
                  <Button
                    label="Verify"
                    class="md:w-[8rem]"
                    :disabled="verifyingReferral || !referral"
                    @click="verifyReferral"
                  />
                </div>
                <!-- Inline status -->
                <p class="text-sm mt-2" :class="referralVerified ? 'text-green-600' : 'text-orange-600'">
                  {{ referralVerified ? '✅ Verified' : '⚠️ You must verify your rider code before proceeding.' }}
                </p>
              </div>

              <!-- Email Step -->
              <div v-if="!otpSent">
                <label for="email" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email Address <span class="text-red-500">*</span></label>
                <InputText 
                  id="email" 
                  type="email" 
                  placeholder="Enter your email" 
                  class="w-full md:w-[30rem] mb-6" 
                  v-model="email"
                  :disabled="role === 'rider' && !referralVerified"
                />
                <Button 
                  label="Send OTP" 
                  class="w-full" 
                  @click="sendOTP"
                  :disabled="isSendOTPDisabled()"
                />
                <!-- NEW: Helper text when disabled -->
                <p v-if="role === 'rider' && !referralVerified" class="text-sm text-orange-600 mt-2 text-center">
                  📋 Please verify your rider code above to enable email verification.
                </p>
              </div>

              <!-- OTP Step -->
              <div v-else-if="!verified">
                <label for="otp" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Enter OTP <span class="text-red-500">*</span></label>
                <div class="flex justify-center mb-6">
                    <InputOtp v-model="otp" :length="6" integerOnly>
                        <template #default="{ attrs, events }">
                            <input
                                v-bind="attrs"
                                v-on="events"
                                class="w-12 h-12 text-2xl text-center border rounded-md border-surface-300 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 text-surface-900 dark:text-surface-0 focus:outline-none focus:ring-2 focus:ring-primary-500 mx-1"
                            />
                        </template>
                    </InputOtp>
                </div>
                <Button label="Verify OTP" class="w-full" @click="verifyOTP" />
              </div>

              <!-- Verified -->
              <div v-else>
                <div class="text-center">
                  <p class="text-green-600 font-medium text-lg mb-4">✅ Email verified successfully!</p>
                  <Button label="Proceed to Final Registration" class="w-full" @click="goToFinalRegistration" />
                </div>
              </div>

              <!-- Message -->
              <p v-if="message" class="text-center text-gray-600 mt-4">{{ message }}</p>
            </div>
          </div>
        </div>
        <!-- End card -->
      </div>
    </div>
  </div>

  <!-- NEW: OTP loading overlay -->
  <Dialog v-model:visible="otpLoading" modal :closable="false" header="Processing">
    <div class="flex justify-center p-6">
      <ProgressSpinner style="width:50px;height:50px" strokeWidth="4" />
    </div>
  </Dialog>
</template>

<style scoped>
.text-surface-900 {
  color: #333;
}
.text-muted-color {
  color: #666;
}
.text-green-600 {
  color: #22c55e;
}
.text-orange-600 {
  color: #f97316;
}
</style>
