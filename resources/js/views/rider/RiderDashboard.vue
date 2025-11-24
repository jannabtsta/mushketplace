<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import axios from 'axios';
import { useRoute } from 'vue-router';

const route = useRoute();

const orders = ref([]);
const loading = ref(false);
const initialLoaded = ref(false);
const saving = ref({});
let poller = null;

const auth = () => {
  const t = localStorage.getItem('token');
  if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const loadOrders = async () => {
  try {
    if (!initialLoaded.value) loading.value = true;
    auth();
    const res = await axios.get('http://127.0.0.1:8000/api/rider/orders');
    const newData = Array.isArray(res.data) ? res.data : [];
    orders.value = newData;
  } catch (e) {
    console.error('Load failed', e);
  } finally {
    if (!initialLoaded.value) {
      initialLoaded.value = true;
      loading.value = false;
    }
  }
};

const acceptOrder = async (o) => {
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/accept`);
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Accept failed');
  } finally {
    saving.value[o.id] = false;
  }
};

const declineOrder = async (o) => {
  if (!confirm(`Decline Order #${o.id}?`)) return;
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/decline`);
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Decline failed');
  } finally {
    saving.value[o.id] = false;
  }
};

const markDelivered = async (o) => {
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/delivered`);
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to mark delivered');
  } finally {
    saving.value[o.id] = false;
  }
};

const markNotDelivered = async (o) => {
  if (!confirm(`Mark Order #${o.id} as NOT delivered?`)) return;
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/not-delivered`);
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to mark not delivered');
  } finally {
    saving.value[o.id] = false;
  }
};

onMounted(async () => {
  await loadOrders();
  poller = setInterval(loadOrders, 5000);
});
onUnmounted(() => poller && clearInterval(poller));

const fmtWeight = (n) => Number(n || 0).toFixed(3);
const fmtTotal = (items) =>
  (items || []).reduce((s, it) => s + (Number(it.price || 0) * Number(it.quantity || 0)), 0).toFixed(2);

// Determine view mode from route meta
const viewMode = computed(() => (route.meta?.riderView === 'history' ? 'history' : 'active'));

// Filtered list: history = delivered only; active = everything except delivered
const displayed = computed(() => {
  const list = orders.value || [];
  return viewMode.value === 'history'
    ? list.filter(o => String(o.status || '').toLowerCase() === 'delivered')
    : list.filter(o => String(o.status || '').toLowerCase() !== 'delivered');
});
</script>

<template>
  <div class="p-6 max-w-5xl mx-auto relative">
    <h1 class="text-3xl font-bold mb-2">
      {{ viewMode === 'history' ? 'Rider Order History' : 'Rider Active Orders' }}
    </h1>
    <p class="text-gray-600 mb-6">
      {{ viewMode === 'history' ? 'Delivered orders' : 'Assigned orders (auto-refresh every 5s).' }}
    </p>

    <!-- Only show loader before first data -->
    <div v-if="loading && !initialLoaded" class="py-8 text-center">Loading…</div>

    <!-- Empty states based on filtered list -->
    <div v-else-if="displayed.length === 0" class="py-8 text-center text-gray-500">
      {{ viewMode === 'history' ? 'No delivered orders.' : 'No assigned orders.' }}
    </div>

    <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div v-for="o in displayed" :key="o.id" class="border rounded-lg p-4 shadow-sm">
        <div class="flex justify-between mb-1">
          <h3 class="font-semibold text-lg">Order #{{ o.id }}</h3>
          <span
            class="px-2 py-1 text-xs rounded-full text-white"
            :class="{
              'bg-blue-600': o.status === 'assigned',
              'bg-green-600': o.status === 'accepted',
              'bg-gray-500': !['assigned','accepted'].includes(o.status)
            }"
          >{{ (o.status || '').replace('_',' ') }}</span>
        </div>
        <p class="text-xs text-gray-500 mb-2">{{ new Date(o.created_at).toLocaleString() }}</p>

        <div class="text-sm mb-3 space-y-1">
          <p><span class="text-gray-600">Customer:</span> {{ o.consumer?.name || '—' }}</p>
          <p><span class="text-gray-600">Contact:</span> {{ o.consumer?.contact || '—' }}</p>
          <p><span class="text-gray-600">Address:</span> {{ o.consumer?.address || '—' }}</p>
          <p><span class="text-gray-600">Total Weight:</span> {{ fmtWeight(o.total_kg) }} kg</p>
        </div>

        <details class="mb-3">
          <summary class="cursor-pointer text-sm font-medium">Items</summary>
          <div class="mt-2 space-y-1 text-sm">
            <div v-for="it in (o.items || [])" :key="it.id" class="flex justify-between border-b pb-1">
              <span>{{ it.name || ('Item ' + (it.id || it.item_id)) }} x{{ it.quantity }}</span>
              <span>₱{{ (Number(it.price || 0) * Number(it.quantity || 0)).toFixed(2) }}</span>
            </div>
            <div class="flex justify-between font-semibold pt-1">
              <span>Total</span>
              <span>₱{{ fmtTotal(o.items) }}</span>
            </div>
          </div>
        </details>

        <!-- Actions: only in active view -->
        <div v-if="viewMode === 'active'">
          <!-- Existing Accept / Decline for assigned -->
          <div class="flex gap-2" v-if="o.status === 'assigned'">
            <button
              class="flex-1 bg-green-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="acceptOrder(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Accept' }}</button>
            <button
              class="flex-1 bg-red-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="declineOrder(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Decline' }}</button>
          </div>

          <!-- Delivered / Not Delivered now for out_for_delivery -->
          <div class="flex gap-2" v-else-if="o.status === 'out_for_delivery'">
            <button
              class="flex-1 bg-blue-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="markDelivered(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Delivered' }}</button>
            <button
              class="flex-1 bg-gray-700 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="markNotDelivered(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Not Delivered' }}</button>
          </div>
        </div>
      </div>
    </div>
  </div>
    
</template>

<style scoped>
/* minimal */
</style>
