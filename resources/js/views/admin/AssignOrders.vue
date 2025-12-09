<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const loading = ref(false);
const saving = ref({});
const orders = ref([]);
const riders = ref([]);
const selection = ref({}); // orderId -> rider_id

const auth = () => {
  const token = localStorage.getItem('token');
  if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const loadRiders = async () => {
  auth();
  const res = await axios.get('http://127.0.0.1:8000/api/admin/riders');
  riders.value = res.data || [];
};

const loadOrders = async () => {
  auth();
  const res = await axios.get('http://127.0.0.1:8000/api/admin/orders-to-assign');
  const rows = (res.data || []).map(o => {
    // ensure items array and total_kg present
    if (typeof o.items === 'string') {
      try { o.items = JSON.parse(o.items) || []; } catch { o.items = []; }
    }
    o.total_kg = Number(o.total_kg || o.items?.reduce((s, it) => s + Number(it.quantity || 0), 0) || 0).toFixed(3);
    return o;
  });
  orders.value = rows;
};

const loadAll = async () => {
  try {
    loading.value = true;
    await Promise.all([loadRiders(), loadOrders()]);
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load data' });
  } finally {
    loading.value = false;
  }
};

onMounted(loadAll);

const canCarry = (r, kg) => {
  const need = parseFloat(kg || 0);
  const avail = parseFloat(r.available_capacity_kilo || 0);
  if (!isFinite(avail) || avail <= 0) return false;
  return avail >= need;
};

const assign = async (order) => {
  const rider_id = selection.value[order.id];
  if (!rider_id) {
    toast.add({ severity: 'warn', summary: 'No rider selected', detail: 'Please select a rider' });
    return;
  }
  saving.value[order.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/admin/orders/${order.id}/assign`, { rider_id });
    toast.add({ severity: 'success', summary: 'Assigned', detail: `Order #${order.id} assigned` });
    await loadOrders();
  } catch (e) {
    console.error(e);
    const msg = e.response?.data?.message || 'Failed to assign rider';
    toast.add({ severity: 'error', summary: 'Error', detail: msg });
  } finally {
    saving.value[order.id] = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-6xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-4">Assigning Orders</h2>
    <div v-if="loading">Loading…</div>

    <div v-else-if="orders.length === 0" class="text-gray-600">No orders to assign.</div>

    <div v-else class="overflow-x-auto">
      <!-- LOW STOCK WARNING -->
      <div v-if="orders.some(o => Number(o.total_kg) < 5)" class="mb-4">
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded">
          <span class="font-bold">Low Stock Alert:</span>
          <span v-for="o in orders.filter(o => Number(o.total_kg) < 5)" :key="o.id">
            Order #{{ o.id }}: {{ o.total_kg }} kg (below minimum 5kg)
          </span>
        </div>
      </div>
      <table class="min-w-[60rem] w-full table-fixed text-sm">
        <thead>
          <tr class="bg-gray-50">
            <th class="p-2 text-left w-20">Order</th>
            <th class="p-2 text-left w-48">Consumer</th>
            <th class="p-2 text-left w-40">Status</th>
            <th class="p-2 text-left w-28">Total KG</th>
            <th class="p-2 text-left w-80">Delivery Address</th>
            <th class="p-2 text-left w-[22rem]">Assign Rider</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="o in orders" :key="o.id" class="border-t align-top">
            <td class="p-2">#{{ o.id }}</td>
            <td class="p-2">
              <div class="font-semibold">{{ o.consumer_name || '-' }}</div>
              <div class="text-xs text-gray-500">{{ new Date(o.created_at).toLocaleString() }}</div>
            </td>
            <td class="p-2 capitalize">{{ (o.status || '').replace('_',' ') }}</td>
            <td class="p-2 font-semibold">{{ o.total_kg }} kg</td>
            <td class="p-2 break-words">{{ o.delivery_address || o.consumer_address || '-' }}</td>
            <td class="p-2">
              <div class="flex flex-col gap-2">
                <select v-model="selection[o.id]" class="p-2 border rounded w-full">
                  <option :value="undefined" disabled>Select rider</option>
                  <option
                    v-for="r in riders"
                    :key="r.rider_id"
                    :value="r.rider_id"
                    :disabled="!canCarry(r, o.total_kg)"
                  >
                    {{ r.name || ('Rider #' + r.rider_id) }} • {{ r.vehicle_type || '—' }}
                    • cap: {{ r.vehicle_capacity_kilo || 0 }}kg
                    • used: {{ r.used_capacity_kilo || 0 }}kg
                    • avail: {{ r.available_capacity_kilo || 0 }}kg
                    <span v-if="!canCarry(r, o.total_kg)"> (insufficient)</span>
                  </option>
                </select>

                <button
                  class="bg-blue-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
                  :disabled="!selection[o.id] || saving[o.id]"
                  @click="assign(o)"
                >
                  {{ saving[o.id] ? 'Assigning...' : 'Assign Rider' }}
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
option:disabled { color: #9ca3af; }
</style>
