<script>
import axios from "axios";
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

export default {
  name: "Login",
  components: {
    FloatingConfigurator
  },
  data() {
    return {
      email: "",
      password: "",
      checked: false,
      errorMessage: "",
      loginLoading: false,
    };
  },
  methods: {
    async loginUser() {
      this.errorMessage = "";
      this.loginLoading = true;
      try {
        const response = await axios.post("http://127.0.0.1:8000/api/login", {
          email: this.email,
          password: this.password,
        });

        if (response.data.status === "success") {
          localStorage.setItem("token", response.data.token);
          localStorage.setItem("user", JSON.stringify(response.data.user));

          // Persist force_password_change flag so Profile and other parts can read it
          if (response.data.force_password_change) {
            localStorage.setItem('force_password_change', 'true');
            // Notify the user; do NOT auto-redirect them. They must go to Profile manually and change password.
            alert('You must change the temporary password sent by email. Please go to Account → Profile to update your password.');
          } else {
            localStorage.removeItem('force_password_change');
          }

          // let other parts of the app know the user has changed
          window.dispatchEvent(new Event('user-changed'));

          alert("Login successful!");

          // if superadmin, send them to Manage Admins page; else use redirect from API or dashboard
          const user = response.data.user || {};
          if (user.role === 'superadmin') {
            this.$router.push('/admin/manage-admins');
          } else {
            const redirect = response.data.redirect || '/';
            this.$router.push(redirect);
          }
        }
      } catch (error) {
        console.error(error);
        this.errorMessage =
          error.response?.data?.message || "Login failed. Please try again.";
      } finally {
        this.loginLoading = false;
      }
    },
  },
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
            <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Welcome to Mushketplace!</div>
            <span class="text-muted-color font-medium">Sign in to continue</span>
          </div>

          <div>
            <label for="email1" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email <span class="text-red-500">*</span></label>
            <InputText id="email1" type="text" placeholder="Email address" class="w-full md:w-[30rem] mb-8" v-model="email" required />

            <label for="password1" class="block text-surface-900 dark:text-surface-0 font-medium text-xl mb-2">Password <span class="text-red-500">*</span></label>
            <Password id="password1" v-model="password" placeholder="Password" :toggleMask="true" class="mb-4" fluid :feedback="false" required />

            <div class="flex items-center justify-between mt-2 mb-8 gap-8">
              <div class="flex items-center">
                <Checkbox v-model="checked" id="rememberme1" binary class="mr-2"></Checkbox>
                <label for="rememberme1">Remember me</label>
              </div>
              <span class="font-medium no-underline ml-2 text-right cursor-pointer text-primary">Forgot password?</span>
            </div>

            <Button label="Log In" class="w-full" @click="loginUser"></Button>

            <p class="text-center text-gray-600 mt-4">
              <router-link to="/register" class="text-orange-600 hover:underline">
                Don’t have an account? Register here.
              </router-link>
            </p>

            <p v-if="errorMessage" class="text-red-600 mt-3 text-center">{{ errorMessage }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>


<style scoped>
.pi-eye {
    transform: scale(1.6);
    margin-right: 1rem;
}

.pi-eye-slash {
    transform: scale(1.6);
    margin-right: 1rem;
}
</style>
