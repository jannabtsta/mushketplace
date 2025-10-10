<script setup>
import Button from "primevue/button";
import { useRouter } from "vue-router";

const router = useRouter();

// Redirect function
const redirectToLogin = (role) => {
  router.push({ name: 'login', state: { role } });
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
        <Button 
          label="Start Shopping" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Consumer')" 
        />
      </div>

      <!-- Admin -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Administrators</h2>
        <p class="mb-4 text-gray-600">
          Manage inventory, orders, and delivery assignments
        </p>
        <Button 
          label="Admin Access" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Administrator')" 
        />
      </div>

      <!-- Riders -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Riders</h2>
        <p class="mb-4 text-gray-600">
          Manage deliveries and update order status
        </p>
        <Button 
          label="Rider Login" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Rider')" 
        />
      </div>
    </div>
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
