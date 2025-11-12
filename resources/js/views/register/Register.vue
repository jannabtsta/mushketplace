<script setup>
import { ref } from 'vue'
import axios from 'axios'
import { useRouter } from 'vue-router'
import FloatingConfigurator from '@/components/FloatingConfigurator.vue'
import InputText from 'primevue/inputtext'
import Button from 'primevue/button'

const email = ref('')
const otp = ref('')
const otpSent = ref(false)
const verified = ref(false)
const message = ref('')

const router = useRouter()

const sendOTP = async () => {
  message.value = ''
  const e = (email.value || '').trim().toLowerCase()
  if (!e) {
    message.value = 'Please enter your email.'
    return
  }

  try {
    // 1) Pre-check email: availability + deliverability
    const check = await axios.post('http://127.0.0.1:8000/api/check-email', { email: e })
    const ok = check.data?.success
    if (!ok) {
      message.value = check.data?.message || 'Email cannot be used.'
      return
    }
    message.value = 'Email looks good. Sending OTP...'

    // 2) Send OTP
    const res = await axios.post('http://127.0.0.1:8000/api/send-otp', { email: e })
    message.value = res.data?.message || 'OTP sent successfully!'
    otpSent.value = true
  } catch (err) {
    message.value = err.response?.data?.message || 'Failed to send OTP'
  }
} 

const verifyOTP = async () => {
  try {
    const res = await axios.post('http://127.0.0.1:8000/api/verify-otp', { email: email.value, otp: otp.value })
    message.value = res.data.message
    verified.value = true
  } catch (err) {
    message.value = 'Invalid OTP'
  }
}

const goToFinalRegistration = () => {
  router.push({ name: 'final-register', query: { email: email.value } })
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

        <!-- New: gradient wrapper + inner card to match other register pages -->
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
                <label for="email" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email Address</label>
                <InputText id="email" type="email" placeholder="Enter your email" class="w-full md:w-[30rem] mb-6" v-model="email" />
                <Button label="Send OTP" class="w-full" @click="sendOTP" />
              </div>

              <!-- OTP Step -->
              <div v-else-if="!verified">
                <label for="otp" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Enter OTP</label>
                <InputText id="otp" type="text" placeholder="Enter the 6-digit OTP" class="w-full md:w-[30rem] mb-6" v-model="otp" />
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
</style>
