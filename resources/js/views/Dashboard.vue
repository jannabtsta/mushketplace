<script setup>

import StatsWidget from '@/components/dashboard/StatsWidget.vue';


import { ref } from "vue";
import Dialog from "primevue/dialog";
import Button from "primevue/button";
import Dropdown from "primevue/dropdown";
import InputText from "primevue/inputtext";
import Password from "primevue/password";

const showAuthDialog = ref(false);
const activeTab = ref("login");

const accountTypes = ["Consumer", "Administrator", "Rider"];
const selectedType = ref("Consumer");

const email = ref("");
const password = ref("");

// open dialog when clicking buttons
const openDialog = (type) => {
  selectedType.value = type;
  showAuthDialog.value = true;
  activeTab.value = "login";
};
</script>

<template>
  <div class="p-6">
    <!-- Header -->
    <div class="text-center mb-10">
      <h1 class="text-4xl font-bold text-brown-700">Welcome to Mushketplace</h1>
      <p class="text-lg text-gray-600">
        Your premier destination for fresh, locally-sourced oyster mushrooms
      </p>
    </div>

    <!-- Role Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">
      <!-- Consumers -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Consumers</h2>
        <p class="mb-4 text-gray-600">
          Browse and order fresh oyster mushrooms delivered to your door
        </p>
        <Button label="Start Shopping" class="w-full bg-orange-600 border-none"
          @click="openDialog('Consumer')" />
      </div>

      <!-- Admin -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Administrators</h2>
        <p class="mb-4 text-gray-600">
          Manage inventory, orders, and delivery assignments
        </p>
        <Button label="Admin Access" class="w-full bg-orange-600 border-none"
          @click="openDialog('Administrator')" />
      </div>

      <!-- Riders -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Riders</h2>
        <p class="mb-4 text-gray-600">
          Manage deliveries and update order status
        </p>
        <Button label="Rider Login" class="w-full bg-orange-600 border-none"
          @click="openDialog('Rider')" />
      </div>
    </div>

    <!-- Auth Dialog -->
    <Dialog v-model:visible="showAuthDialog" modal header="Welcome Back" class="w-96 rounded-xl">
      <!-- Tabs -->
      <div class="flex justify-around mb-4">
        <button
          class="px-4 py-2 rounded-t-lg font-semibold"
          :class="activeTab === 'login' ? 'bg-orange-600 text-white' : 'bg-gray-200'"
          @click="activeTab = 'login'"
        >
          Login
        </button>
        <button
          class="px-4 py-2 rounded-t-lg font-semibold"
          :class="activeTab === 'register' ? 'bg-orange-600 text-white' : 'bg-gray-200'"
          @click="activeTab = 'register'"
        >
          Register
        </button>
      </div>

      <!-- Login Form -->
      <div v-if="activeTab === 'login'">
        <Dropdown v-model="selectedType" :options="accountTypes" placeholder="Account Type" class="w-full mb-3" />
        <InputText v-model="email" placeholder="Email" class="w-full mb-3" />
        <Password v-model="password" placeholder="Password" class="w-full mb-3" toggleMask />
        <Button label="Sign In" class="w-full bg-orange-600 border-none" />
      </div>

      <!-- Register Form -->
      <div v-else>
        <Dropdown v-model="selectedType" :options="accountTypes" placeholder="Account Type" class="w-full mb-3" />
        <InputText placeholder="Full Name" class="w-full mb-3" />
        <InputText placeholder="Email" class="w-full mb-3" />
        <Password placeholder="Password" class="w-full mb-3" toggleMask />
        <Password placeholder="Confirm Password" class="w-full mb-3" toggleMask />
        <Button label="Create Account" class="w-full bg-orange-600 border-none" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
.text-brown-700 {
  color: #7b3f00; /* Mushroom-brown color */
}
.bg-orange-600 {
  background-color: #d2691e !important; /* Dark orange */
}
</style>