<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useRouter } from 'vue-router';
import { useToast } from 'primevue/usetoast';
import { onUnmounted } from 'vue';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const router = useRouter();
const toast = useToast();

const totals = ref([]);
const history = ref([]);
const loading = ref(false);

const loadDashboard = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.get('http://127.0.0.1:8000/api/stocks');
    totals.value = res.data.totals || [];
    history.value = res.data.history || [];
  } catch (err) {
    console.error('Failed to load dashboard', err);
    if (err.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin', life: 4000 });
    } else {
      toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load dashboard', life: 4000 });
    }
  } finally {
    loading.value = false;
  }
};

onMounted(loadDashboard);

// add: simple polling
let dashTimer = null;
onMounted(() => {
  dashTimer = setInterval(loadDashboard, 5000); // 5s
});

// clear when component is destroyed
onUnmounted(() => {
  if (dashTimer) clearInterval(dashTimer);
});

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

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
      <div v-for="c in cards" :key="c.route" class="cursor-pointer transform transition hover:scale-105" @click="go(c.route)">
        <div :class="`${c.color} text-white rounded-xl p-6 shadow-lg animate-fade-in-up`">
          <div class="text-xl font-semibold">{{ c.label }}</div>
          <div class="mt-4 opacity-90">Click to manage</div>
        </div>
      </div>
    </div>

    <h2 class="text-2xl font-semibold mb-4">Total Stocks by Variant</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
      <div v-for="t in totals" :key="t.item_id" class="p-4 bg-white rounded-lg shadow">
        <div class="text-lg font-medium">{{ t.item_name || t.item_variant || '—' }}</div>
        <div class="text-sm text-gray-600">{{ t.item_variant ? `Variant: ${t.item_variant}` : '' }}</div>
        <div class="mt-3 text-2xl font-bold">{{ Number(t.total_qty).toFixed(3) }} kg</div>
        <div class="text-sm text-gray-500">Total sales: ₱{{ Number(t.total_sales).toFixed(2) }}</div>
      </div>
    </div>

    <h2 class="text-2xl font-semibold mb-4">Stock History</h2>
    <div class="overflow-auto bg-white rounded-lg shadow">
      <table class="min-w-full">
        <thead class="bg-gray-100">
          <tr>
            <th class="p-3 text-left">ID</th>
            <th class="p-3 text-left">Item</th>
            <th class="p-3 text-left">Variant</th>
            <th class="p-3 text-left">Qty (kg)</th>
            <th class="p-3 text-left">Total Sales (₱)</th>
            <th class="p-3 text-left">Farmer</th>
            <th class="p-3 text-left">Added At</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in history" :key="h.id" class="border-t">
            <td class="p-3">{{ h.id }}</td>
            <td class="p-3">{{ h.item_master?.name || h.itemMaster?.name || '—' }}</td>
            <td class="p-3">{{ h.item_master?.variant || h.itemMaster?.variant || '—' }}</td>
            <td class="p-3">{{ Number(h.qty).toFixed(3) }}</td>
            <td class="p-3">₱{{ Number(h.total_sales).toFixed(2) }}</td>
            <td class="p-3">{{ h.farmer?.business_name || h.farmer_id || '—' }}</td>
            <td class="p-3">{{ new Date(h.created_at).toLocaleString() }}</td>
          </tr>
          <tr v-if="history.length === 0">
            <td class="p-3" colspan="7">No history found.</td>
          </tr>
        </tbody>
      </table>
    </div>
    <Dialog v-model:visible="loading" modal :closable="false" header="Refreshing">
      <div class="flex justify-center p-6">
        <ProgressSpinner strokeWidth="4" style="width:42px;height:42px" />
      </div>
    </Dialog>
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
