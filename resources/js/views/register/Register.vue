<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'
import FloatingConfigurator from '@/components/FloatingConfigurator.vue'
import InputText from 'primevue/inputtext'
import InputOtp from 'primevue/inputotp';
import Button from 'primevue/button'
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const email = ref('');
const otp = ref('');
const otpSent = ref(false);
const verified = ref(false);
const message = ref('');
// NEW: track if email is already registered
const emailAlreadyRegistered = ref(false);

const router = useRouter()
const otpLoading = ref(false);

const sendOTP = async () => {
  message.value = '';
  emailAlreadyRegistered.value = false; // reset flag

  const e = (email.value || '').trim().toLowerCase();
  if (!e) {
    message.value = 'Please enter your email.';
    return;
  }

  otpLoading.value = true;
  try {
    // 1) Pre-check email: availability + deliverability
    const check = await axios.post('http://127.0.0.1:8000/api/check-email', { email: e })
    const ok = check.data?.success
    if (!ok) {
      message.value = check.data?.message || 'Email cannot be used.'
      // NEW: check if it's already registered
      if (check.data?.available === false) {
        emailAlreadyRegistered.value = true;
      }
      return
    }
    message.value = 'Email looks good. Sending OTP...'

    // 2) Send OTP
    const res = await axios.post('http://127.0.0.1:8000/api/send-otp', { email: e })
    message.value = res.data?.message || 'OTP sent successfully!'
    otpSent.value = true
  } catch (err) {
    message.value = err.response?.data?.message || 'Failed to send OTP'
    // NEW: check if error indicates already registered
    if (err.response?.status === 409 || (err.response?.data?.message || '').toLowerCase().includes('already registered')) {
      emailAlreadyRegistered.value = true;
    }
  } finally {
    otpLoading.value = false;
  }
};

const verifyOTP = async () => {
  try {
    const res = await axios.post('http://127.0.0.1:8000/api/verify-otp', { email: email.value, otp: otp.value })
    message.value = res.data.message
    verified.value = true
  } catch (err) {
    message.value = 'Invalid OTP'
  }
};

const goToFinalRegistration = async () => {
  // Consumer-only registration
  router.push({ name: 'final-register', query: { email: email.value, role: 'consumer' } })
};

const goBack = () => {
  if (verified.value) {
    verified.value = false;
    return;
  }
  if (otpSent.value) {
    otpSent.value = false;
    otp.value = '';
    message.value = '';
    return;
  }
  if (window.history.length > 1) router.back();
  else router.push({ name: 'landing' });
};

const isSendOTPDisabled = () => {
  if (!email.value || !email.value.trim()) return true;
  return false;
};
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
    <div class="flex flex-row gap-12 items-start justify-center">
      <div class="flex flex-col items-center justify-center">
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
              <!-- Email Step -->
              <div v-if="!otpSent">
                <label for="email" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Email Address <span class="text-red-500">*</span>
                </label>
                <InputText
                  id="email"
                  type="email"
                  placeholder="Enter your email"
                  class="w-full md:w-[30rem] mb-6"
                  v-model="email"
                />
                <Button
                  label="Send OTP"
                  class="w-full"
                  @click="sendOTP"
                  :disabled="isSendOTPDisabled()"
                />
                
                <!-- NEW: Go to Login button when email is already registered -->
                <div v-if="emailAlreadyRegistered" class="mt-4 text-center">
                  <Button
                    label="Go to Login"
                    class="w-full"
                    severity="secondary"
                    @click="router.push({ name: 'login' })"
                  />
                </div>
              </div>

              <!-- OTP Step -->
              <div v-else-if="!verified">
                <label for="otp" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">
                  Enter OTP <span class="text-red-500">*</span>
                </label>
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

              <p v-if="message" class="text-center text-gray-600 mt-4">{{ message }}</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <Dialog v-model:visible="otpLoading" modal :closable="false" header="Processing">
    <div class="flex justify-center p-6">
      <ProgressSpinner style="width:50px;height:50px" strokeWidth="4" />
    </div>
  </Dialog>
</template>

<style scoped>
.text-surface-900 { color: #333; }
.text-muted-color { color: #666; }
.text-green-600 { color: #22c55e; }
</style>
