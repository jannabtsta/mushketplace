<script>
import axios from "axios";
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';

export default {
  name: "ForgotPassword",
  components: {
    FloatingConfigurator
  },
  data() {
    return {
      step: 1, // 1: Email, 2: OTP, 3: New Password
      email: "",
      otp: "",
      password: "",
      confirmPassword: "",
      loading: false,
      message: "",
      errorMessage: ""
    };
  },
  methods: {
    async sendOtp() {
      this.errorMessage = "";
      this.message = "";
      if (!this.email) {
        this.errorMessage = "Please enter your email.";
        return;
      }
      this.loading = true;
      try {
        // Replace with your actual API endpoint
        const response = await axios.post("https://mushroom.on-forge.com/api/forgot-password/send-otp", {
          email: this.email
        });
        if (response.data.status === "success") {
            this.step = 2;
            this.message = "OTP sent to your email.";
        } else {
            this.errorMessage = response.data.message || "Failed to send OTP.";
        }
      } catch (error) {
        this.errorMessage = error.response?.data?.message || "Error sending OTP.";
      } finally {
        this.loading = false;
      }
    },
    async verifyOtp() {
      this.errorMessage = "";
      this.message = "";
      if (!this.otp) {
        this.errorMessage = "Please enter the OTP.";
        return;
      }
      this.loading = true;
      try {
        // Replace with your actual API endpoint
        const response = await axios.post("https://mushroom.on-forge.com/api/forgot-password/verify-otp", {
          email: this.email,
          otp: this.otp
        });
        if (response.data.status === "success") {
            this.step = 3;
            this.message = "OTP verified. Please enter new password.";
        } else {
            this.errorMessage = response.data.message || "Invalid OTP.";
        }
      } catch (error) {
        this.errorMessage = error.response?.data?.message || "Error verifying OTP.";
      } finally {
        this.loading = false;
      }
    },
    async resetPassword() {
      this.errorMessage = "";
      if (!this.password || !this.confirmPassword) {
        this.errorMessage = "Please enter and confirm your new password.";
        return;
      }
      if (this.password !== this.confirmPassword) {
        this.errorMessage = "Passwords do not match.";
        return;
      }
      this.loading = true;
      try {
        // Replace with your actual API endpoint
        const response = await axios.post("https://mushroom.on-forge.com/api/forgot-password/reset", {
          email: this.email,
          otp: this.otp,
          password: this.password,
          password_confirmation: this.confirmPassword
        });
        if (response.data.status === "success") {
            alert("Password reset successful! Please login.");
            this.$router.push('/login');
        } else {
            this.errorMessage = response.data.message || "Failed to reset password.";
        }
      } catch (error) {
        this.errorMessage = error.response?.data?.message || "Error resetting password.";
      } finally {
        this.loading = false;
      }
    }
  }
};
</script>

<template>
  <FloatingConfigurator />
  <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
    <div class="flex flex-col items-center justify-center">
      <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
        <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
          <div class="text-center mb-8">
            <h2>🍄</h2>
            <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Account Recovery</div>
            <span class="text-muted-color font-medium">Follow the steps to reset your password</span>
          </div>

          <!-- Step 1: Email -->
          <div v-if="step === 1">
            <label for="email" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email</label>
            <InputText id="email" type="text" placeholder="Enter your email" class="w-full md:w-[30rem] mb-8" v-model="email" />
            <Button label="Send OTP" class="w-full" @click="sendOtp" :loading="loading"></Button>
          </div>

          <!-- Step 2: OTP -->
          <div v-if="step === 2">
            <label for="otp" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Enter OTP</label>
            <div class="flex justify-center mb-8">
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
            <Button label="Verify OTP" class="w-full" @click="verifyOtp" :loading="loading"></Button>
            <div class="text-center mt-4">
                <span class="cursor-pointer text-primary hover:underline" @click="step = 1">Back to Email</span>
            </div>
          </div>

          <!-- Step 3: New Password -->
          <div v-if="step === 3">
            <label for="password" class="block text-surface-900 dark:text-surface-0 font-medium text-xl mb-2">New Password</label>
            <Password id="password" v-model="password" placeholder="New Password" :toggleMask="true" class="mb-4" fluid :feedback="true" />
            
            <label for="confirmPassword" class="block text-surface-900 dark:text-surface-0 font-medium text-xl mb-2">Confirm Password</label>
            <Password id="confirmPassword" v-model="confirmPassword" placeholder="Confirm Password" :toggleMask="true" class="mb-8" fluid :feedback="false" />

            <Button label="Reset Password" class="w-full" @click="resetPassword" :loading="loading"></Button>
          </div>

          <p v-if="message" class="text-green-600 mt-3 text-center">{{ message }}</p>
          <p v-if="errorMessage" class="text-red-600 mt-3 text-center">{{ errorMessage }}</p>

          <p class="text-center text-gray-600 mt-4">
            <router-link to="/login" class="text-orange-600 hover:underline">
              Back to Login
            </router-link>
          </p>

        </div>
      </div>
    </div>
  </div>
</template>
