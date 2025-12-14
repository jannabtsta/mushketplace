<script setup>
import { ref, onMounted, computed, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();
const requests = ref([]);
const loading = ref(false);
const uploading = ref(false);
const fileMap = ref({});

// NEW: selling price map and invoice dialog state
const itemPriceMap = ref({});
const showInvoiceDialog = ref(false);
const invoiceRequest = ref(null);

// NEW: proof viewer state
const showProofDialog = ref(false);
const proofUrl = ref(null);

// NEW: custom verify confirmation modal state
const showVerifyConfirm = ref(false);
const verifyingOrderId = ref(null);
const verifyMessage = computed(() => verifyingOrderId.value ? `Verify proof for Order #${verifyingOrderId.value}?` : '');
// NEW: reject confirm state
const showRejectConfirm = ref(false);
const rejectingOrderId = ref(null);
const rejectMessage = computed(() => rejectingOrderId.value ? `Reject proof for Order #${rejectingOrderId.value}?` : '');

const token = localStorage.getItem('token');
if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
else delete axios.defaults.headers.common['Authorization'];

const loadItemMasters = async () => {
  try {
    const res = await axios.get('https://mushroom.on-forge.com/api/item-masters');
    const map = {};
    (res.data || []).forEach(im => {
      const id = Number(im.id);
      const sp = Number(im.selling_price);
      if (Number.isFinite(id) && Number.isFinite(sp)) map[id] = sp;
    });
    itemPriceMap.value = map;
  } catch (e) {
    console.error(e);
  }
};

let pollTimer = null; // NEW: poll timer handle

const load = async () => {
  loading.value = true;
  try {
    // NOTE: backend now returns both gcash_requests (type='request') and
    // orders awaiting verification (type='order')
    const res = await axios.get('/api/gcash/requests');
    requests.value = res.data || [];
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load requests' });
  } finally {
    loading.value = false;
  }
};

onMounted(async () => {
  await Promise.all([loadItemMasters(), load()]);
  // NEW: start polling every 5 seconds for real-time updates
  if (!pollTimer) {
    pollTimer = setInterval(load, 5000);
  }
});

// NEW: clear poll on component unmount
onUnmounted(() => {
  if (pollTimer) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
});

const onFileChange = (id, e) => {
  fileMap.value[id] = e.target.files[0];
};

const upload = async (id) => {
  const file = fileMap.value[id];
  if (!file) {
    toast.add({ severity: 'warn', summary: 'No file', detail: 'Please choose a QR image' });
    return;
  }
  const fd = new FormData();
  fd.append('qr', file);
  uploading.value = true;
  try {
    const res = await axios.post(`/api/gcash/requests/${id}/upload`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    toast.add({ severity: 'success', summary: 'Sent', detail: res.data.message });
    await load();
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Upload failed' });
  } finally {
    uploading.value = false;
  }
};

// NEW: verify an order's uploaded proof (admin confirms proof)
const promptVerify = (orderId) => {
  verifyingOrderId.value = orderId;
  showVerifyConfirm.value = true;
};
const confirmVerify = async () => {
  const orderId = verifyingOrderId.value;
  showVerifyConfirm.value = false;
  if (!orderId) return;
  try {
    const res = await axios.post(`/api/gcash/orders/${orderId}/verify`);
    toast.add({ severity: 'success', summary: 'Verified', detail: res.data.message || 'Order marked as paid' });
    await load();
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Verification failed' });
  } finally {
    verifyingOrderId.value = null;
  }
};
const cancelVerify = () => {
  showVerifyConfirm.value = false;
  verifyingOrderId.value = null;
};

// NEW: reject flow
const promptReject = (orderId) => {
  rejectingOrderId.value = orderId;
  showRejectConfirm.value = true;
};
const confirmReject = async () => {
  const orderId = rejectingOrderId.value;
  showRejectConfirm.value = false;
  if (!orderId) return;
  try {
    const res = await axios.post(`/api/gcash/orders/${orderId}/reject`);
    toast.add({ severity: 'warn', summary: 'Rejected', detail: res.data.message || 'Payment proof rejected. Consumer will re-upload.', life: 3000 });
    await load();
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Rejection failed', life: 3000 });
  } finally {
    rejectingOrderId.value = null;
  }
};
const cancelReject = () => {
  showRejectConfirm.value = false;
  rejectingOrderId.value = null;
};

// helpers for invoice using selling price
const getSellingPriceForItem = (it) => {
  const id = Number(it?.item_id ?? it?.id);
  const sp = itemPriceMap.value[id];
  const fallback = parseFloat(it?.price || 0);
  return (Number.isFinite(sp) && sp > 0) ? sp : fallback;
};
const orderSubtotal = (req) => {
  const items = req?.items || [];
  return items.reduce((sum, it) => sum + (getSellingPriceForItem(it) * Number(it.quantity || 0)), 0);
};
const getDeliveryCharge = (req) => {
  const v = req?.delivery_charge ?? req?.user_delivery_fee ?? 0;
  return parseFloat(v) || 0;
};

// NEW: total kg and overweight fee
const totalKgFromItems = (req) => {
  const items = req?.items || [];
  return items.reduce((kg, it) => kg + Number(it.quantity || 0), 0);
};
const getOverweightFee = (req) => {
  const kg = totalKgFromItems(req);
  const over = Math.max(0, kg - 10);
  return over * 10;
};

const grandTotal = (req) => {
  const delivery = getDeliveryCharge(req);
  const qualityFee = parseFloat(req?.quality_fee || 0);
  const subtotal = orderSubtotal(req);
  const applies = !!req?.quality_fee_applies || ((req?.status||'').toLowerCase()==='delivery_failed');
  // NEW: overweight fee
  const overweight = getOverweightFee(req);

  if (applies) {
    const pm = String(req?.payment_method || '').toLowerCase();
    return pm === 'cod'
      ? subtotal + delivery + qualityFee + overweight
      : delivery + qualityFee + overweight;
  }

  return subtotal + delivery + overweight;
};

const openInvoice = (req) => {
  invoiceRequest.value = req;
  showInvoiceDialog.value = true;
};
const closeInvoice = () => {
  showInvoiceDialog.value = false;
  invoiceRequest.value = null;
};
const printInvoice = () => window.print();

// NEW: view proof functions
const viewProof = (url) => {
  if (!url) return;
  proofUrl.value = url;
  showProofDialog.value = true;
};
const closeProof = () => {
  showProofDialog.value = false;
  proofUrl.value = null;
};
</script>

<template>
  <div class="p-6 max-w-7xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-4">Pending GCash Requests</h2>
    <div v-if="loading">Loading…</div>

    <!-- LOW STOCK WARNING -->
    <div v-if="requests.some(r => totalKgFromItems(r) < 5)" class="mb-4">
      <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded">
        <span class="font-bold">Low Stock Alert:</span>
        <span v-for="r in requests.filter(r => totalKgFromItems(r) < 5)" :key="r.id">
          Request #{{ r.id }}: {{ totalKgFromItems(r).toFixed(3) }} kg (below minimum 5kg)
        </span>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="min-w-[66rem] w-full table-fixed text-sm">
        <thead>
          <tr>
            <th class="p-2 text-left w-16">ID</th>
            <th class="p-2 text-left w-56">Email / Customer</th>
            <th class="p-2 text-left w-24">Order</th>
            <th class="p-2 text-left w-32">Total</th>
          
            <th class="p-2 text-left w-48">Created</th>
            <th class="p-2 text-left w-[22rem]">Action</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in requests" :key="r.id" class="border-t align-top">
            <td class="p-2">{{ r.type === 'order' ? ('O#' + r.order_id) : r.id }}</td>
            <td class="p-2 break-words">
              <div v-if="r.type === 'order'">
                <div class="font-semibold">{{ r.consumer_name || r.email }}</div>
                <div class="text-xs text-gray-500">{{ r.email }}</div>
              </div>
              <div v-else>
                {{ r.email }}
              </div>
            </td>
            <td class="p-2">{{ r.order_id || '-' }}</td>
            <td class="p-2">₱{{ (parseFloat(r.total_amount || 0) + (parseFloat(r.delivery_charge || 0))).toFixed(2) }}</td>
           
            <td class="p-2">{{ new Date(r.created_at || r.order_created_at || r.created_at).toLocaleString() }}</td>
            <td class="p-2">
              <div class="flex flex-wrap items-center gap-2">
                <button class="bg-slate-200 px-3 py-1 rounded whitespace-nowrap" :disabled="!r.order_id" @click="openInvoice(r)">View Invoice</button>

                <!-- For gcash request rows: allow attaching QR and sending (existing flow) -->
                <template v-if="r.type === 'request'">
                  <input type="file" accept="image/*" class="w-48 shrink-0" @change="onFileChange(r.id, $event)" />
                  <button class="bg-green-600 text-white px-3 py-1 rounded whitespace-nowrap" @click="upload(r.id)">Upload & Send</button>
                </template>

                <!-- For orders awaiting verification: show uploaded proof preview and Verify button -->
                <template v-else-if="r.type === 'order'">
                  <div v-if="r.attachment" class="flex flex-col gap-2">
                    <div class="flex items-center gap-2">
                      <img v-if="r.attachment" :src="r.attachment" alt="proof" class="w-16 h-16 object-cover border rounded" />
                      <!-- NEW: View Proof button -->
                      <button class="bg-blue-600 text-white px-3 py-1 rounded whitespace-nowrap" @click="viewProof(r.attachment)">View Proof</button>
                    </div>
                    
                    <!-- NEW: display proof reference -->
                    <div v-if="r.proof_reference" class="text-sm text-gray-700">
                      <span class="font-semibold">Reference:</span> {{ r.proof_reference }}
                    </div>
                  </div>
                  <!-- CHANGED: open custom confirm instead of native confirm -->
                  <button class="bg-amber-600 text-white px-3 py-1 rounded whitespace-nowrap" @click="promptVerify(r.order_id)">Verify Proof</button>
                  <!-- NEW: Reject Proof -->
                  <button class="bg-red-600 text-white px-3 py-1 rounded whitespace-nowrap" @click="promptReject(r.order_id)">Reject Proof</button>
                </template>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Invoice Dialog -->
    <div v-if="showInvoiceDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-2xl w-full relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closeInvoice">✖</button>
        <div class="mb-4">
          <h3 class="text-2xl font-bold">Invoice</h3>
          <p class="text-sm text-gray-600">Order #{{ invoiceRequest?.order_id }} • {{ invoiceRequest?.order_created_at ? new Date(invoiceRequest.order_created_at).toLocaleString() : '' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-4 text-sm mb-4">
          <div>
            <p class="text-gray-600">Customer</p>
            <p class="font-semibold">{{ invoiceRequest?.consumer_name || invoiceRequest?.email }}</p>
          

            <!-- NEW: show proof reference if present -->
            <div v-if="invoiceRequest?.proof_reference" class="mt-3 text-sm">
              <span class="font-semibold">Payment Reference:</span> {{ invoiceRequest.proof_reference }}
            </div>
          </div>
          <div>
            <p class="text-gray-600">Payment Method</p>
            <p class="font-semibold uppercase">GCASH</p>
          </div>
        </div>

        <div class="border rounded">
          <div class="grid grid-cols-12 bg-gray-50 px-3 py-2 text-xs font-semibold">
            <div class="col-span-6">Item</div>
            <div class="col-span-2 text-right">Qty</div>
            <div class="col-span-2 text-right">Price</div>
            <div class="col-span-2 text-right">Total</div>
          </div>
          <div v-for="it in (invoiceRequest?.items || [])" :key="it.id" class="grid grid-cols-12 px-3 py-2 text-sm border-t">
            <div class="col-span-6">{{ it.name }}<span v-if="it.variant"> ({{ it.variant }})</span></div>
            <div class="col-span-2 text-right">{{ it.quantity }}</div>
            <div class="col-span-2 text-right">₱{{ getSellingPriceForItem(it).toFixed(2) }}</div>
            <div class="col-span-2 text-right">₱{{ (getSellingPriceForItem(it) * Number(it.quantity || 0)).toFixed(2) }}</div>
          </div>
        </div>

        <div class="mt-4 flex justify-end">
          <div class="w-full sm:w-80">
            <div class="flex justify-between text-sm">
              <span>Subtotal</span>
              <span>₱{{ orderSubtotal(invoiceRequest).toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-sm mt-1">
              <span>Delivery Charge</span>
              <span>₱{{ getDeliveryCharge(invoiceRequest).toFixed(2) }}</span>
            </div>
            <!-- CHANGED: show quality fee when permanent flag applies -->
            <div v-if="(invoiceRequest?.quality_fee_applies || (invoiceRequest?.status === 'delivery_failed')) && invoiceRequest?.quality_fee"
                 class="flex justify-between text-sm mt-1 text-red-600">
              <span>Quality Fee (15%)</span>
              <span>₱{{ parseFloat(invoiceRequest.quality_fee).toFixed(2) }}</span>
            </div>
            <!-- NEW: Overweight Fee -->
            <div v-if="getOverweightFee(invoiceRequest) > 0" class="flex justify-between text-sm mt-1 text-amber-700">
              <span>Overweight Fee (₱10/kg over 10kg)</span>
              <span>₱{{ getOverweightFee(invoiceRequest).toFixed(2) }}</span>
            </div>
            <div class="flex justify-between text-lg font-bold mt-2 border-t pt-2">
              <span>Grand Total</span>
              <span>₱{{ grandTotal(invoiceRequest).toFixed(2) }}</span>
            </div>
          </div>
        </div>

        <div class="mt-6 flex justify-end gap-2">
          <button class="bg-gray-200 px-4 py-2 rounded" @click="closeInvoice">Close</button>
          <button class="bg-blue-600 text-white px-4 py-2 rounded" @click="printInvoice">Print</button>
        </div>
      </div>
    </div>

    <!-- NEW: Proof Viewer Dialog (fix closing) -->
    <Dialog
      v-model:visible="showProofDialog"
      modal
      header="Payment Proof"
      :closable="true"
      :dismissableMask="true"
    >
      <div class="p-2">
        <img v-if="proofUrl" :src="proofUrl" alt="Payment Proof" class="max-h-[70vh] w-auto mx-auto object-contain border rounded" />
        <!-- NEW: explicit close button -->
        <div class="mt-3 flex justify-end">
          <button class="bg-gray-200 px-3 py-1 rounded" @click="closeProof">Close</button>
        </div>
      </div>
    </Dialog>

    <!-- NEW: Verify Confirmation Modal -->
    <div v-if="showVerifyConfirm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-5 w-full max-w-sm shadow-lg">
        <h3 class="text-lg font-semibold mb-3">Confirm</h3>
        <p class="text-sm text-gray-800 mb-5">{{ verifyMessage }}</p>
        <div class="flex gap-2 justify-end">
          <button class="px-4 py-2 rounded bg-gray-200" @click="cancelVerify">Cancel</button>
          <button class="px-4 py-2 rounded bg-amber-600 text-white" @click="confirmVerify">OK</button>
        </div>
      </div>
    </div>

    <!-- NEW: Reject Confirmation Modal -->
    <div v-if="showRejectConfirm" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-5 w-full max-w-sm shadow-lg">
        <h3 class="text-lg font-semibold mb-3">Confirm</h3>
        <p class="text-sm text-gray-800 mb-5">{{ rejectMessage }}</p>
        <div class="flex gap-2 justify-end">
          <button class="px-4 py-2 rounded bg-gray-200" @click="cancelReject">Cancel</button>
          <button class="px-4 py-2 rounded bg-red-600 text-white" @click="confirmReject">OK</button>
        </div>
      </div>
    </div>

    <Dialog :visible="uploading" modal :closable="false" header="Processing Upload">
      <div class="flex justify-center p-6">
        <!-- REPLACED: spinner -> global loading GIF -->
        <img src="/images/loadingMush.gif" alt="Processing..." style="width:200px;height:200px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
</style>
