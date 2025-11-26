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
const now = ref(Date.now());
let clock = null;
const autoDeclined = new Set();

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
    checkAutoDecline();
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

const declineOrder = async (o, force = false) => {
  if (!force && !confirm(`Decline Order #${o.id}?`)) return;
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/decline`);
    autoDeclined.delete(o.id);
    await loadOrders();
  } catch (e) {
    if (force) autoDeclined.delete(o.id);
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

const markDroppedOff = async (o) => {
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/dropped-off`);
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to mark dropped off');
  } finally {
    saving.value[o.id] = false;
  }
};

const podOrder = ref(null);
const podFiles = ref([]);
const showPodDialog = ref(false);
const uploadingPod = ref(false);
const onPodFileChange = (event) => {
  const picked = Array.from(event?.target?.files || []);
  picked.forEach(f => {
    if (!podFiles.value.some(x => x.name === f.name && x.size === f.size)) {
      podFiles.value.push(f);
    }
  });
  event.target.value = '';
};

const removePodFile = (idx) => {
  podFiles.value.splice(idx, 1);
};

const openPodDialog = (o) => {
  podOrder.value = o;
  podFiles.value = [];
  showPodDialog.value = true;
};

const uploadPod = async () => {
  if (!podOrder.value || !podFiles.value.length) {
    alert('Select at least one proof image.');
    return;
  }
  uploadingPod.value = true;
  try {
    auth();
    const fd = new FormData();
    podFiles.value.forEach(f => fd.append('proof[]', f));
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${podOrder.value.id}/delivery-proof`, fd, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
    showPodDialog.value = false;
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to upload proof');
  } finally {
    uploadingPod.value = false;
  }
};

onMounted(async () => {
  await loadOrders();
  poller = setInterval(loadOrders, 5000);
  clock = setInterval(() => {
    now.value = Date.now();
    checkAutoDecline();
  }, 1000);
});
onUnmounted(() => {
  poller && clearInterval(poller);
  clock && clearInterval(clock);
});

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

const assignmentDeadline = (o) => {
  const base = o.assignment_started_at || o.updated_at || o.created_at;
  if (!base) return null;
  return new Date(base).getTime() + 20 * 60 * 1000;
};

const remainingMs = (o) => {
  const deadline = assignmentDeadline(o);
  if (!deadline) return null;
  return deadline - now.value;
};

const countdownLabel = (o) => {
  const ms = remainingMs(o);
  if (ms == null) return '—';
  if (ms <= 0) return '00:00';
  const totalSeconds = Math.floor(ms / 1000);
  const mm = Math.floor(totalSeconds / 60);
  const ss = totalSeconds % 60;
  return `${String(mm).padStart(2, '0')}:${String(ss).padStart(2, '0')}`;
};

const checkAutoDecline = () => {
  (orders.value || []).forEach(o => {
    if (String(o.status || '').toLowerCase() === 'assigned') {
      const ms = remainingMs(o);
      if (ms != null && ms <= 0 && !autoDeclined.has(o.id) && !saving.value[o.id]) {
        autoDeclined.add(o.id);
        declineOrder(o, true);
      }
    } else {
      autoDeclined.delete(o.id);
    }
  });
};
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
          <p v-if="o.status === 'assigned'" class="mt-2 text-lg text-red-600 text-center">
            Accept within {{ countdownLabel(o) }} or it auto-declines.
          </p>
          <div class="flex gap-2" v-else-if="o.status === 'out_for_delivery'">
            <button
              class="flex-1 bg-emerald-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="markDroppedOff(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Dropped-off' }}</button>
          </div>
          <div class="flex flex-col gap-2" v-else-if="o.status === 'dropped_off'">
            <button
              class="w-full bg-purple-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="openPodDialog(o)"
            >
              {{ o.proof_of_delivery_path ? 'Re-upload Proof' : 'Upload Proof of Delivery' }}
            </button>
            <button
              class="w-full bg-blue-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id] || !o.proof_of_delivery_path"
              @click="markDelivered(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Mark Delivered' }}</button>
            <p class="text-xs text-gray-600" v-if="!o.proof_of_delivery_path">Upload proof to enable “Delivered”.</p>
            <a
              v-else
              :href="o.proof_of_delivery_path"
              target="_blank"
              class="text-xs text-blue-600 underline text-center"
            >View current proof</a>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div v-if="showPodDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-5 w-full max-w-md">
      <h3 class="text-lg font-semibold mb-3">Upload Proof of Delivery</h3>
      <p class="text-sm text-gray-600 mb-4">Order #{{ podOrder?.id }}</p>
      <input type="file" accept="image/*,.pdf" @change="onPodFileChange" class="mb-3 w-full" />
      <div class="text-xs text-gray-500 mb-4">{{ podFiles.length }} file(s) selected</div>

      <div v-if="podFiles.length" class="flex flex-wrap gap-2 mb-4">
        <div
          v-for="(f,i) in podFiles"
          :key="f.name + '-' + f.lastModified + '-' + i"
          class="border rounded p-2 text-xs flex flex-col items-center w-24"
        >
          <div class="truncate w-full" :title="f.name">{{ f.name }}</div>
          <div class="text-[10px] text-gray-500">{{ (f.size/1024).toFixed(1) }} KB</div>
          <button
            type="button"
            @click="removePodFile(i)"
            class="mt-1 bg-red-500 text-white rounded px-1 py-0.5 text-[10px]"
          >x</button>
        </div>
      </div>

      <div class="flex gap-2">
        <button
          class="flex-1 bg-purple-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
          :disabled="uploadingPod"
          @click="uploadPod"
        >{{ uploadingPod ? 'Uploading…' : 'Upload' }}</button>
        <button class="flex-1 bg-gray-400 text-white px-3 py-2 rounded" @click="showPodDialog = false">Cancel</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* minimal */
</style>
