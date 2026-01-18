<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import axios from 'axios';
import { useRoute } from 'vue-router';
import { useToast } from 'primevue/usetoast';

const route = useRoute();
const toast = useToast();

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
  // REMOVE native confirm prompt usage; rely on our custom modal
  // if (!force && !confirm(`Decline Order #${o.id}?`)) return;
  if (!force && !o) return; // guard, handled by modal confirm
  if (saving.value[o.id]) return;
  saving.value[o.id] = true;
  try {
    auth();
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${o.id}/decline`);
    autoDeclined.delete(o.id);
    await loadOrders();
  } catch (e) {
    if (force && o) autoDeclined.delete(o.id);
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

// CHANGED: markNotDelivered uses custom modal; remove native confirm
const markNotDelivered = async (o) => {
  // NEW: require proof first
  if (!o.proof_of_delivery_path) {
    alert('Upload proof before marking not delivered.');
    return;
  }
  // removed window.confirm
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

// NEW: payment proof upload state
const popOrder = ref(null);
const popFiles = ref([]);
const showPopDialog = ref(false);
const uploadingPop = ref(false);

const openPopDialog = (o) => {
  popOrder.value = o;
  popFiles.value = [];
  showPopDialog.value = true;
};
const onPopFileChange = (e) => {
  const picked = Array.from(e?.target?.files || []);
  picked.forEach(f => {
    if (!popFiles.value.some(x => x.name === f.name && x.size === f.size)) {
      popFiles.value.push(f);
    }
  });
  e.target.value = '';
};
const removePopFile = (idx) => { popFiles.value.splice(idx, 1); };
const uploadPop = async () => {
  if (!popOrder.value || !popFiles.value.length) {
    alert('Select at least one payment proof file.');
    return;
  }
  uploadingPop.value = true;
  try {
    auth();
    const fd = new FormData();
    popFiles.value.forEach(f => fd.append('proof[]', f));
    await axios.post(`http://127.0.0.1:8000/api/rider/orders/${popOrder.value.id}/payment-proof`, fd, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });
    showPopDialog.value = false;
    await loadOrders();
  } catch (e) {
    alert(e.response?.data?.message || 'Failed to upload payment proof');
  } finally {
    uploadingPop.value = false;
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

const fmtWeight = (n) => Number(n || 0).toFixed(2);
const fmtTotal = (items) =>
  (items || []).reduce((s, it) => s + (Number(it.price || 0) * Number(it.quantity || 0)), 0).toFixed(2);

// Determine view mode from route meta
const viewMode = computed(() => (route.meta?.riderView === 'history' ? 'history' : 'active'));

// CHANGED: history includes delivered + not_delivered + delivery_failed
// Active excludes delivered, not_delivered, delivery_failed
const displayed = computed(() => {
  const list = orders.value || [];
  return viewMode.value === 'history'
    ? list.filter(o => {
        const s = String(o.status || '').toLowerCase();
        return ['delivered','not_delivered','delivery_failed'].includes(s);
      })
    : list.filter(o => {
        const s = String(o.status || '').toLowerCase();
        return !['delivered','not_delivered','delivery_failed'].includes(s);
      });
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

const showInvoice = ref(false);
const invoiceOrder = ref(null);

const orderSubtotal = (o) => {
  const items = o?.items || [];
  return items.reduce((s, it) => s + (Number(it.price || 0) * Number(it.quantity || 0)), 0);
};
const getDeliveryCharge = (o) => parseFloat(o?.delivery_charge || 0) || 0;

// NEW: compute total kg from items
const totalKgFromItems = (o) => {
  const items = o?.items || [];
  return items.reduce((kg, it) => kg + Number(it.quantity || 0), 0);
};
// NEW: overweight fee: ₱10 per kg above 10kg
const getOverweightFee = (o) => {
  const kg = totalKgFromItems(o);
  const over = Math.max(0, kg - 10);
  return over * 10;
};

const grandTotal = (o) => {
  const delivery = getDeliveryCharge(o);
  const qualityFee = parseFloat(o?.quality_fee || 0);
  const subtotal = orderSubtotal(o);
  const applies = !!o?.quality_fee_applies || ((o?.status||'').toLowerCase()==='delivery_failed');
  // NEW: add overweight fee
  const overweight = getOverweightFee(o);

  if (applies) {
    const pm = String(o?.payment_method || '').toLowerCase();
    return pm === 'cod'
      ? subtotal + delivery + qualityFee + overweight
      : delivery + qualityFee + overweight;
  }
  return subtotal + delivery + overweight;
};

const openInvoice = (o) => { invoiceOrder.value = o; showInvoice.value = true; };
const closeInvoice = () => { showInvoice.value = false; invoiceOrder.value = null; };

// NEW: Status descriptions
const getStatusDescription = (status) => {
    const s = (status || '').toLowerCase();
    const map = {
        pending: 'Order placed, waiting for admin processing.',
        awaiting_payment: 'Waiting for customer to upload proof of payment.',
        awaiting_verification: 'Payment proof uploaded, waiting for admin verification.',
        paid: 'Payment verified. Order is being prepared.',
        assigned: 'Rider assigned. Waiting for acceptance.',
        accepted: 'Rider accepted. Order is being prepared for pickup.',
        packed: 'Order packed and ready for pickup.',
        out_for_delivery: 'Rider has picked up the order and is on the way.',
        dropped_off: 'Rider has arrived at delivery location.',
        delivered: 'Order successfully delivered.',
        delivery_failed: 'Delivery attempt failed.',
        cancelled: 'Order has been cancelled.',
        refund_pending: 'Refund request is under review.',
        refund_approved: 'Refund request approved.',
        refund_denied: 'Refund request denied.',
        not_delivered: 'Delivery marked as unsuccessful.'
    };
    return map[s] || 'No description available.';
};

// NEW: Show description on click (for mobile)
const showStatusInfo = (status) => {
    const desc = getStatusDescription(status);
    toast.add({ severity: 'info', summary: 'Status Info', detail: desc, life: 3000 });
};

// NEW: proof viewer state (mirror MyOrders)
const showProofViewerDialog = ref(false);
const proofUrl = ref(null);

// NEW: custom decline confirmation modal state
const showDeclineConfirm = ref(false);
const decliningOrder = ref(null);
const declineMessage = computed(() => decliningOrder.value ? `Decline Order #${decliningOrder.value.id}?` : '');

const promptDecline = (o) => {
  decliningOrder.value = o;
  showDeclineConfirm.value = true;
};
const confirmDecline = async () => {
  const o = decliningOrder.value;
  showDeclineConfirm.value = false;
  if (!o) return;
  await declineOrder(o, true); // use force to skip any confirm branch
  decliningOrder.value = null;
};
const cancelDecline = () => {
  showDeclineConfirm.value = false;
  decliningOrder.value = null;
};

// NEW: custom "Not Delivered" confirmation modal state
const showNotDeliveredConfirm = ref(false);
const notDeliveredOrder = ref(null);
const notDeliveredMessage = computed(() =>
  notDeliveredOrder.value ? `Mark Order #${notDeliveredOrder.value.id} as NOT delivered?` : ''
);

const promptNotDelivered = (o) => {
  // guard: require proof first, matches action’s guard
  if (!o.proof_of_delivery_path ||
      (String(o.payment_method || '').toLowerCase() === 'cod' && !o.proof_of_payment_path)) {
    // keep existing hints rendered below buttons; no alert needed here
    return;
  }
  notDeliveredOrder.value = o;
  showNotDeliveredConfirm.value = true;
};
const confirmNotDelivered = async () => {
  const o = notDeliveredOrder.value;
  showNotDeliveredConfirm.value = false;
  if (!o) return;
  await markNotDelivered(o);
  notDeliveredOrder.value = null;
};
const cancelNotDelivered = () => {
  showNotDeliveredConfirm.value = false;
  notDeliveredOrder.value = null;
};

// NEW: custom "Delivered" confirmation modal state
const showDeliveredConfirm = ref(false);
const deliveredOrder = ref(null);
const deliveredMessage = computed(() =>
  deliveredOrder.value ? `Mark Order #${deliveredOrder.value.id} as delivered?` : ''
);

const promptDelivered = (o) => {
  // guard: match existing button disable conditions
  if (!o.proof_of_delivery_path ||
      (String(o.payment_method || '').toLowerCase() === 'cod' && !o.proof_of_payment_path)) {
    return;
  }
  deliveredOrder.value = o;
  showDeliveredConfirm.value = true;
};
const confirmDelivered = async () => {
  const o = deliveredOrder.value;
  showDeliveredConfirm.value = false;
  if (!o) return;
  await markDelivered(o);
  deliveredOrder.value = null;
};
const cancelDelivered = () => {
  showDeliveredConfirm.value = false;
  deliveredOrder.value = null;
};

// NEW: Vehicle capacity thresholds and multipliers
const vehicleCapacities = {
  motorcycle: { max: 10, multiplier: 1, label: 'Motorcycle' },
  sedan: { max: 100, multiplier: 2, label: 'Sedan' },
  suv: { max: 250, multiplier: 2.5, label: 'SUV' },
  van: { max: 400, multiplier: 3.33, label: 'Van' }
};

// NEW: Determine vehicle type based on total kg
const getVehicleForWeight = (kg) => {
  const weight = Number(kg) || 0;
  if (weight <= vehicleCapacities.motorcycle.max) return 'motorcycle';
  if (weight <= vehicleCapacities.sedan.max) return 'sedan';
  if (weight <= vehicleCapacities.suv.max) return 'suv';
  return 'van';
};

// NEW: Get vehicle info for display
const getVehicleInfo = (order) => {
  const kg = totalKgFromItems(order);
  const type = getVehicleForWeight(kg);
  return { ...vehicleCapacities[type], type };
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
          <div class="flex items-center gap-2">
            <button
              class="px-2 py-1 text-xs border rounded"
              @click="openInvoice(o)"
            >View Invoice</button>

            <div class="flex items-center gap-1">
                <span
                  class="px-2 py-1 text-xs rounded-full text-white"
                  :class="{
                    'bg-blue-600': o.status === 'assigned',
                    'bg-green-600': o.status === 'accepted',
                    'bg-gray-500': !['assigned','accepted'].includes(o.status)
                  }"
                >{{ (o.status || '').replace('_',' ') }}</span>
                <i 
                    class="pi pi-info-circle text-gray-400 cursor-pointer" 
                    v-tooltip.top="getStatusDescription(o.status)"
                    @click="showStatusInfo(o.status)"
                ></i>
            </div>
          </div>
        </div>
        <p class="text-xs text-gray-500 mb-2">{{ new Date(o.created_at).toLocaleString() }}</p>

        <div class="text-sm mb-3 space-y-1">
          <p><span class="text-gray-600">Customer:</span> {{ o.consumer?.name || '—' }}</p>
          <p><span class="text-gray-600">Contact:</span> {{ o.consumer?.contact || '—' }}</p>
          <p><span class="text-gray-600">Address:</span> {{ o.consumer?.address || '—' }}</p>
          <p><span class="text-gray-600">Total Weight:</span> {{ fmtWeight(o.total_kg) }} kg</p>
          <div v-if="o.delivery_instructions" class="bg-blue-50 p-2 rounded border border-blue-100">
            <p class="text-xs font-semibold text-blue-800">Delivery Instructions:</p>
            <p class="text-sm text-blue-900">{{ o.delivery_instructions }}</p>
          </div>
        </div>

        <!-- REPLACED: Items section -->
        <details class="mt-3">
          <summary class="cursor-pointer font-semibold text-sm text-gray-700 hover:text-gray-900 flex items-center gap-2 py-2">
            <i class="pi pi-box text-base"></i>
            Order Items ({{ o.items?.length || 0 }})
          </summary>
          <div class="mt-3 space-y-3 bg-gray-50 p-4 rounded-lg border border-gray-200">
            <div
              v-for="it in (o.items || [])"
              :key="it.id || it.item_id"
              class="flex gap-3 bg-white p-3 rounded-lg shadow-sm border border-gray-100 hover:shadow-md transition-shadow"
            >
              <!-- Item Image Placeholder -->
              <div class="w-16 h-16 flex-shrink-0 bg-gray-200 rounded-lg flex items-center justify-center overflow-hidden">
                <img
                  v-if="it.image_url"
                  :src="it.image_url"
                  :alt="it.name || ('Item ' + (it.id || it.item_id))"
                  class="w-full h-full object-cover"
                />
                <i v-else class="pi pi-image text-gray-400 text-2xl"></i>
              </div>

              <!-- Item Details -->
              <div class="flex-1 flex flex-col justify-between">
                <div>
                  <h4 class="font-semibold text-gray-800 text-sm">{{ it.name || ('Item ' + (it.id || it.item_id)) }}</h4>
                  <p v-if="it.variant" class="text-xs text-gray-500 mt-0.5">
                    <span class="font-medium">Variant:</span> {{ it.variant }}
                  </p>
                </div>

                <div class="flex items-center justify-between mt-2">
                  <div class="flex items-center gap-2 text-xs text-gray-600">
                    <span class="px-2 py-1 bg-gray-100 rounded font-medium">Qty: {{ it.quantity }}</span>
                    <span class="text-gray-400">×</span>
                    <span class="font-medium">₱{{ Number(it.price || 0).toFixed(2) }}</span>
                  </div>

                  <div class="text-right">
                    <p class="text-xs text-gray-500">Subtotal</p>
                    <p class="font-bold text-blue-600">
                      ₱{{ (Number(it.price || 0) * Number(it.quantity || 0)).toFixed(2) }}
                    </p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Summary Footer -->
            <div class="border-t border-gray-300 pt-3 mt-3">
              <div class="flex justify-between items-center">
                <span class="text-sm font-semibold text-gray-700">Items Subtotal</span>
                <span class="text-lg font-bold text-gray-900">₱{{ fmtTotal(o.items) }}</span>
              </div>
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
              @click="promptDecline(o)"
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
            <!-- Enable upload regardless of existing proof -->
            <button
              class="w-full bg-purple-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="openPodDialog(o)"
            >
              Upload Proof of Delivery
            </button>

            <!-- NEW: Upload Proof of Payment (COD only) -->
            <button
              v-if="String(o.payment_method || '').toLowerCase() === 'cod'"
              class="w-full bg-amber-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="saving[o.id]"
              @click="openPopDialog(o)"
            >
              Upload Proof of Payment (COD)
            </button>

            <!-- Keep actions disabled until required proofs are present -->
            <button
              class="w-full bg-blue-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="
                saving[o.id] ||
                !o.proof_of_delivery_path ||
                (String(o.payment_method || '').toLowerCase() === 'cod' && !o.proof_of_payment_path)
              "
              @click="promptDelivered(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Mark Delivered' }}</button>
            <button
              class="w-full bg-red-600 text-white px-3 py-2 rounded disabled:bg-gray-400"
              :disabled="
                saving[o.id] ||
                !o.proof_of_delivery_path ||
                (String(o.payment_method || '').toLowerCase() === 'cod' && !o.proof_of_payment_path)
              "
              @click="promptNotDelivered(o)"
            >{{ saving[o.id] ? 'Processing…' : 'Mark Not Delivered' }}</button>

            <p class="text-xs text-gray-600" v-if="!o.proof_of_delivery_path">
              Upload proof of delivery to enable actions.
            </p>
            <p class="text-xs text-amber-700" v-else-if="String(o.payment_method || '').toLowerCase() === 'cod' && !o.proof_of_payment_path">
              Upload proof of payment (COD) to enable actions.
            </p>

            <!-- Proof preview section (delivery) -->
            <div v-else class="mt-2">
              <p class="text-xs text-gray-700 mb-1">Current proof:</p>
              <div class="flex flex-col items-center">
                <template v-if="/\.(png|jpg|jpeg|gif|webp)$/i.test(o.proof_of_delivery_path)">
                  <img
                    :src="o.proof_of_delivery_path"
                    alt="Proof of Delivery"
                    class="w-full max-w-xs h-auto object-contain border rounded"
                  />
                </template>
                <template v-else>
                  <a
                    :href="o.proof_of_delivery_path"
                    target="_blank"
                    class="text-xs text-blue-600 underline"
                  >Open current proof</a>
                </template>
              </div>

              <!-- Optional gallery -->
              <div v-if="Array.isArray(o.proof_of_delivery_paths) && o.proof_of_delivery_paths.length" class="mt-3">
                <p class="text-xs text-gray-700 mb-1">Additional proofs:</p>
                <div class="flex flex-wrap gap-2">
                  <div v-for="(p, i) in o.proof_of_delivery_paths" :key="i" class="flex items-center justify-center">
                    <template v-if="/\.(png|jpg|jpeg|gif|webp)$/i.test(p)">
                      <img
                        :src="p"
                        alt="Proof"
                        class="w-20 h-20 object-cover border rounded cursor-pointer hover:opacity-80"
                        @click="window.open(p, '_blank')"
                      />
                    </template>
                    <template v-else>
                      <a :href="p" target="_blank" class="text-xs text-blue-600 underline">Open file</a>
                    </template>
                  </div>
                </div>
              </div>

              <!-- View Proof (Fullscreen) -->
              <div class="mt-2">
                <button
                  class="px-3 py-1 rounded border text-sm bg-blue-500 text-white hover:bg-blue-600"
                  @click="proofUrl = o.proof_of_delivery_path; showProofViewerDialog = true"
                >
                  View Proof (Fullscreen)
                </button>
              </div>
            </div>

            <!-- NEW: Payment proof preview and fullscreen viewer -->
            <div
              v-if="String(o.payment_method || '').toLowerCase() === 'cod' && o.proof_of_payment_path"
              class="mt-3"
            >
              <p class="text-xs text-gray-700 mb-1">Payment proof (COD):</p>
              <div class="flex flex-col items-center">
                <template v-if="/\.(png|jpg|jpeg|gif|webp)$/i.test(o.proof_of_payment_path)">
                  <img
                    :src="o.proof_of_payment_path"
                    alt="Proof of Payment"
                    class="w-full max-w-xs h-auto object-contain border rounded"
                  />
                </template>
                <template v-else>
                  <a
                    :href="o.proof_of_payment_path"
                    target="_blank"
                    class="text-xs text-blue-600 underline"
                  >Open payment proof</a>
                </template>
              </div>
              <div class="mt-2">
                <button
                  class="px-3 py-1 rounded border text-sm bg-blue-500 text-white hover:bg-blue-600"
                  @click="proofUrl = o.proof_of_payment_path; showProofViewerDialog = true"
                >
                  View Proof (Fullscreen)
                </button>
              </div>
            </div>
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

  <!-- NEW: Invoice Dialog -->
  <div v-if="showInvoice" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-6 w-full max-w-2xl relative">
      <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closeInvoice">✖</button>
      <div class="mb-4">
        <h3 class="text-2xl font-bold">Invoice</h3>
        <p class="text-sm text-gray-600">Order #{{ invoiceOrder?.id }} • {{ invoiceOrder?.created_at ? new Date(invoiceOrder.created_at).toLocaleString() : '' }}</p>
      </div>

      <div class="grid grid-cols-2 gap-4 text-sm mb-4">
        <div>
          <p class="text-gray-600">Customer</p>
          <p class="font-semibold">{{ invoiceOrder?.consumer?.name || '—' }}</p>
          <p class="text-gray-600 mt-2">Delivery Address</p>
          <p class="font-semibold">{{ invoiceOrder?.consumer?.address || '—' }}</p>
        </div>
        <div>
          <p class="text-gray-600">Status</p>
          <p class="font-semibold capitalize">{{ (invoiceOrder?.status || '').replace('_',' ') }}</p>
          <p class="text-gray-600 mt-2">Payment Method</p>
          <p class="font-semibold uppercase">{{ invoiceOrder?.payment_method || '-' }}</p>
        </div>
      </div>

      <div class="border rounded">
        <div class="grid grid-cols-12 bg-gray-50 px-3 py-2 text-xs font-semibold">
          <div class="col-span-6">Item</div>
          <div class="col-span-2 text-right">Qty</div>
          <div class="col-span-2 text-right">Price</div>
          <div class="col-span-2 text-right">Total</div>
        </div>
        <div v-for="it in (invoiceOrder?.items || [])" :key="it.id" class="grid grid-cols-12 px-3 py-2 text-sm border-t">
          <div class="col-span-6">{{ it.name }}<span v-if="it.variant"> ({{ it.variant }})</span></div>
          <div class="col-span-2 text-right">{{ it.quantity }}</div>
          <div class="col-span-2 text-right">₱{{ Number(it.price || 0).toFixed(2) }}</div>
          <div class="col-span-2 text-right">₱{{ (Number(it.price || 0) * Number(it.quantity || 0)).toFixed(2) }}</div>
        </div>
      </div>

      <div class="mt-4 flex justify-end">
        <div class="w-full sm:w-80">
          <div class="flex justify-between text-sm">
            <span>Subtotal</span>
            <span>₱{{ orderSubtotal(invoiceOrder).toFixed(2) }}</span>
          </div>

          <!-- NEW: Vehicle type indicator -->
          <div class="flex justify-between text-sm mt-1 text-blue-600">
            <span class="flex items-center gap-1">
              <span>{{ getVehicleInfo(invoiceOrder).label === 'Motorcycle' ? '🏍️' : 
                       getVehicleInfo(invoiceOrder).label === 'Sedan' ? '🚗' : 
                       getVehicleInfo(invoiceOrder).label === 'SUV' ? '🚙' : '🚐' }}</span>
              {{ getVehicleInfo(invoiceOrder).label }} Delivery
              <span class="text-xs text-gray-500">({{ totalKgFromItems(invoiceOrder).toFixed(2) }}kg)</span>
            </span>
            <span class="text-xs text-gray-500">{{ (getVehicleInfo(invoiceOrder).multiplier * 100).toFixed(0) }}% rate</span>
          </div>

          <div class="flex justify-between text-sm mt-1">
            <span>Delivery Charge</span>
            <span>₱{{ getDeliveryCharge(invoiceOrder).toFixed(2) }}</span>
          </div>
          <!-- CHANGED: show quality fee when permanent flag applies -->
          <div v-if="(invoiceOrder?.quality_fee_applies || ((invoiceOrder?.status||'').toLowerCase()==='delivery_failed')) && invoiceOrder?.quality_fee"
               class="flex justify-between text-sm mt-1 text-red-600">
            <span>Quality Fee (15%)</span>
            <span>₱{{ parseFloat(invoiceOrder.quality_fee).toFixed(2) }}</span>
          </div>
          <!-- NEW: Overweight Fee -->
          <div v-if="getOverweightFee(invoiceOrder) > 0" class="flex justify-between text-sm mt-1 text-amber-700">
            <span>Overweight Fee (₱10/kg over 10kg)</span>
            <span>₱{{ getOverweightFee(invoiceOrder).toFixed(2) }}</span>
          </div>
          <div class="flex justify-between text-lg font-bold mt-2 border-t pt-2">
            <span>Grand Total</span>
            <span>₱{{ grandTotal(invoiceOrder).toFixed(2) }}</span>
          </div>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button class="bg-gray-200 px-4 py-2 rounded" @click="closeInvoice">Close</button>
      </div>
    </div>
  </div>

  <!-- NEW: Proof Viewer Dialog (mirror MyOrders) -->
  <Dialog
    v-model:visible="showProofViewerDialog"
    modal
    header="Proof of Delivery"
    :closable="true"
    :dismissableMask="true"
  >
    <div class="p-2">
      <img v-if="proofUrl" :src="proofUrl" alt="Proof of Delivery" class="max-h-[70vh] w-auto mx-auto object-contain border rounded" />
      <div class="mt-3 flex justify-end">
        <button class="bg-gray-200 px-3 py-1 rounded" @click="showProofViewerDialog = false; proofUrl = null">Close</button>
      </div>
    </div>
  </Dialog>

  <!-- NEW: Payment Proof Dialog -->
  <div v-if="showPopDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-5 w-full max-w-md">
      <h3 class="text-lg font-semibold mb-3">Upload Proof of Payment (COD)</h3>
      <p class="text-sm text-gray-600 mb-4">Order #{{ popOrder?.id }}</p>
      <input type="file" accept="image/*,.pdf" multiple @change="onPopFileChange" class="mb-3 w-full" />
      <div class="text-xs text-gray-500 mb-4">{{ popFiles.length }} file(s) selected</div>

      <div v-if="popFiles.length" class="flex flex-wrap gap-2 mb-4">
        <div v-for="(f,i) in popFiles" :key="f.name + '-' + f.lastModified + '-' + i" class="border rounded p-2 text-xs flex flex-col items-center w-24">
          <div class="truncate w-full" :title="f.name">{{ f.name }}</div>
          <div class="text-[10px] text-gray-500">{{ (f.size/1024).toFixed(1) }} KB</div>
          <button type="button" @click="removePopFile(i)" class="mt-1 bg-red-500 text-white rounded px-1 py-0.5 text-[10px]">x</button>
        </div>
      </div>

      <div class="flex gap-2">
        <button class="flex-1 bg-amber-600 text-white px-3 py-2 rounded disabled:bg-gray-400" :disabled="uploadingPop" @click="uploadPop">
          {{ uploadingPop ? 'Uploading…' : 'Upload' }}
        </button>
        <button class="flex-1 bg-gray-400 text-white px-3 py-2 rounded" @click="showPopDialog = false">Cancel</button>
      </div>
    </div>
  </div>

  <!-- NEW: Decline Confirmation Modal -->
  <div v-if="showDeclineConfirm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-5 w-full max-w-sm shadow-lg">
      <h3 class="text-lg font-semibold mb-3">Confirm</h3>
      <p class="text-sm text-gray-800 mb-5">{{ declineMessage }}</p>
      <div class="flex gap-2 justify-end">
        <button class="px-4 py-2 rounded bg-gray-200" @click="cancelDecline">Cancel</button>
        <button class="px-4 py-2 rounded bg-red-600 text-white" @click="confirmDecline">OK</button>
      </div>
    </div>
  </div>

  <!-- NEW: Not Delivered Confirmation Modal -->
  <div v-if="showNotDeliveredConfirm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-5 w-full max-w-sm shadow-lg">
      <h3 class="text-lg font-semibold mb-3">Confirm</h3>
      <p class="text-sm text-gray-800 mb-5">{{ notDeliveredMessage }}</p>
      <div class="flex gap-2 justify-end">
        <button class="px-4 py-2 rounded bg-gray-200" @click="cancelNotDelivered">Cancel</button>
        <button class="px-4 py-2 rounded bg-red-600 text-white" @click="confirmNotDelivered">OK</button>
      </div>
    </div>
  </div>

  <!-- NEW: Delivered Confirmation Modal -->
  <div v-if="showDeliveredConfirm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-lg p-5 w-full max-w-sm shadow-lg">
      <h3 class="text-lg font-semibold mb-3">Confirm</h3>
      <p class="text-sm text-gray-800 mb-5">{{ deliveredMessage }}</p>
      <div class="flex gap-2 justify-end">
        <button class="px-4 py-2 rounded bg-gray-200" @click="cancelDelivered">Cancel</button>
        <button class="px-4 py-2 rounded bg-blue-600 text-white" @click="confirmDelivered">OK</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* minimal */
</style>
