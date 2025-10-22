<script setup>
import { useRouter } from 'vue-router';
const router = useRouter();

const cards = [
  { label: 'Add Farmer', route: '/admin/farmer-details/add', color: 'bg-green-500' },
  { label: 'Add Stock', route: '/admin/addstock', color: 'bg-blue-500' },
  { label: 'Add Rider Referral', route: '/admin/rider-referral', color: 'bg-purple-500' },
  { label: 'Add Item Variants', route: '/admin/item-masters', color: 'bg-orange-500' }
];

function go(route) {
  router.push(route);
}
</script>

<template>
  <div class="p-8">
    <h1 class="text-3xl font-bold mb-6">Admin Dashboard</h1>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
      <div v-for="c in cards" :key="c.route" class="cursor-pointer transform transition hover:scale-105" @click="go(c.route)">
        <div :class="`${c.color} text-white rounded-xl p-6 shadow-lg animate-fade-in-up`">
          <div class="text-xl font-semibold">{{ c.label }}</div>
          <div class="mt-4 opacity-90">Click to manage</div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.animate-fade-in-up {
  animation: fadeInUp 400ms ease both;
}
@keyframes fadeInUp {
  from { transform: translateY(8px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}
</style>
