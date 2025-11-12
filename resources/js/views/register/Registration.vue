<script setup>
import apiClient from '@/axios.js';
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref, onMounted } from 'vue';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Checkbox from 'primevue/checkbox';
import Button from 'primevue/button';
import { useRouter, useRoute } from 'vue-router';

const router = useRouter();
const route = useRoute();

// ✅ Form data
const form = ref({
  email: '',
  password: '',
  password_confirmation: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  contact_no: '',
  address: '',
  barangay: '',
  municipality: '',
  province: '',
  birth_day: '',
  role: null,
  status: 'pending',
});

const message = ref('');
const checked = ref(false);

const roles = ref([
  { label: 'Consumer', value: 'consumer' },
  { label: 'Rider', value: 'rider' },
]);

onMounted(() => {
  form.value.email = route.query.email || '';
});

// Client-side quick validations before API call
function validateClient(form) {
  const errs = [];

  // Required basics
  if (!form.first_name || !form.last_name) errs.push('First and Last name are required.');
  if (!form.email) errs.push('Email is required.');
  if (!form.password) errs.push('Password is required.');
  if (form.password !== form.password_confirmation) errs.push('Passwords do not match.');
  if (!form.role) errs.push('Please select an account type.');

  // Birthdate 18+
  if (form.birth_day) {
    const bd = new Date(form.birth_day);
    const now = new Date();
    const adult = new Date(now.getFullYear() - 18, now.getMonth(), now.getDate());
    if (bd > adult) errs.push('You must be at least 18 years old.');
  } else {
    errs.push('Birth date is required.');
  }

  // Password strength: min 8, upper, lower, digit, symbol
  if (form.password) {
    const strong = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*#?&^._-]).{8,}$/;
    if (!strong.test(form.password)) {
      errs.push('Password must include upper, lower, number, and symbol and be at least 8 characters.');
    }
  }

  // Contact number: 10-15 digits, optional +
  if (form.contact_no) {
    const phone = /^\+?[0-9]{10,15}$/;
    if (!phone.test(form.contact_no)) errs.push('Contact number must be 10-15 digits and may start with +.');
  }

  return errs;
}

// ✅ Register function
const registerUser = async () => {
  // Client-side guard
  const errs = validateClient(form.value);
  if (errs.length) {
    message.value = errs[0];
    return;
  }

  try {
    const res = await apiClient.post("http://127.0.0.1:8000/api/register", form.value);

    console.log("📦 Register response:", res.data);

    const data = res.data?.data;
    if (!data) {
      console.error("❌ No data returned from API");
      message.value = "Unexpected server response. Please try again.";
      return;
    }

    // ✅ Extract values exactly as your backend returns them
    const token = data.token;
    const userId = data.user_id;
    const role = data.role;

    // ✅ Save to localStorage
    if (token) localStorage.setItem("token", token);
    if (userId) localStorage.setItem("user_id", userId);

    // ✅ Route based on role
    if (role === "consumer") {
      router.push({ name: "finalRegisterConsumer" });
    } else if (role === "rider") {
      router.push({ name: "finalRegisterRider" });
    } else {
      router.push({ name: "home" });
    }

  } catch (err) {
    console.error("❌ Registration error:", err.response?.data || err);
    message.value =
      err.response?.data?.message ||
      Object.values(err.response?.data?.errors || {}).flat().join(", ") ||
      "Something went wrong.";
  }
};
    
</script>


<template>
    <FloatingConfigurator />
    <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
        <div class="flex flex-row gap-12 items-start justify-center">

            <!-- FORM Container (Left) -->
            <div class="flex flex-col items-center justify-center">
                <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
                    <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
                        <div class="text-center mb-8">
                            <h2>🍄</h2>
                            <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Welcome to Mushketplace!</div>
                            <span class="text-muted-color font-medium">Sign up to continue</span>
                        </div>

                        <div>
                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">First Name</label>
                            <InputText v-model="form.first_name" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Middle Name</label>
                            <InputText v-model="form.middle_name" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Last Name</label>
                            <InputText v-model="form.last_name" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email</label>
                            <InputText v-model="form.email" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Password</label>
                            <InputText type="password" v-model="form.password" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Confirm Password</label>
                            <InputText type="password" v-model="form.password_confirmation" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Contact Number</label>
                            <InputText v-model="form.contact_no" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Address</label>
                            <InputText v-model="form.address" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Barangay</label>
                            <InputText v-model="form.barangay" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Municipality</label>
                            <InputText v-model="form.municipality" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Province</label>
                            <InputText v-model="form.province" class="w-full md:w-[30rem] mb-4" />

                            <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Birth Date</label>
                            <InputText type="date" v-model="form.birth_day" class="w-full md:w-[30rem] mb-8" />

                            <div class="card flex justify-center mb-8">
                                <Select v-model="form.role" :options="roles" optionLabel="label" optionValue="value" placeholder="Select Account Type" class="w-full md:w-56" />
                            </div>

                            <div class="flex items-center justify-between mt-2 mb-8 gap-8">
                                <div class="flex items-center">
                                    <Checkbox v-model="checked" id="rememberme1" binary class="mr-2" />
                                    <label for="rememberme1">Remember me</label>
                                </div>
                               
                            </div>

                            <Button label="Sign Up" class="w-full" @click="registerUser" />
                            <p class="mt-4 text-center text-sm text-gray-600">{{ message }}</p>
                        </div>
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
