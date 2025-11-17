<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const requests = ref([]);
const loading = ref(false);
const fileMap = ref({});

// NEW: selling price map and invoice dialog state
const itemPriceMap = ref({});
const showInvoiceDialog = ref(false);
const invoiceRequest = ref(null);

const token = localStorage.getItem('token');
if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
else delete axios.defaults.headers.common['Authorization'];

const loadItemMasters = async () => {
  try {
    const res = await axios.get('http://127.0.0.1:8000/api/item-masters');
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

const load = async () => {
  loading.value = true;
  try {
    const res = await axios.get('/api/gcash/requests');
    // ensure items array is parsed in case backend returns string
    const rows = (res.data || []).map(r => {
      if (typeof r.items === 'string') {
        try { r.items = JSON.parse(r.items) || []; } catch { r.items = []; }
      }
      return r;
    });
    requests.value = rows;
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load requests' });
  } finally {
    loading.value = false;
  }
};

onMounted(async () => {
  await Promise.all([loadItemMasters(), load()]);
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
  try {
    const res = await axios.post(`/api/gcash/requests/${id}/upload`, fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    toast.add({ severity: 'success', summary: 'Sent', detail: res.data.message });
    await load();
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Upload failed' });
  }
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
const grandTotal = (req) => orderSubtotal(req) + getDeliveryCharge(req);

const openInvoice = (req) => {
  invoiceRequest.value = req;
  showInvoiceDialog.value = true;
};
const closeInvoice = () => {
  showInvoiceDialog.value = false;
  invoiceRequest.value = null;
};
const printInvoice = () => window.print();
</script>

<template>
  <div class="p-6 max-w-4xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-4">Pending GCash Requests</h2>
    <div v-if="loading">Loading…</div>

    <!-- NEW: horizontal scroll container to keep table inside card -->
    <div class="overflow-x-auto">
      <table class="min-w-[60rem] w-full table-fixed text-sm">
        <thead>
          <tr>
            <th class="p-2 text-left w-16">ID</th>
            <th class="p-2 text-left w-56">Email</th>
            <th class="p-2 text-left w-24">Order</th>
            <th class="p-2 text-left w-32">Total</th>
            <th class="p-2 text-left w-96">Delivery Address</th>
            <th class="p-2 text-left w-48">Created</th>
            <th class="p-2 text-left w-[22rem]">Action</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in requests" :key="r.id" class="border-t align-top">
            <td class="p-2">{{ r.id }}</td>
            <td class="p-2 break-words">{{ r.email }}</td>
            <td class="p-2">{{ r.order_id || '-' }}</td>
            <td class="p-2">₱{{ (parseFloat(r.total_amount || 0) + getDeliveryCharge(r)).toFixed(2) }}</td>
            <td class="p-2 break-words">{{ r.delivery_address || '-' }}</td>
            <td class="p-2">{{ new Date(r.created_at).toLocaleString() }}</td>
            <td class="p-2">
              <!-- NEW: flex-wrap so controls don’t push table width -->
              <div class="flex flex-wrap items-center gap-2">
                <button class="bg-slate-200 px-3 py-1 rounded whitespace-nowrap" :disabled="!r.order_id" @click="openInvoice(r)">View Invoice</button>
                <input type="file" accept="image/*" class="w-48 shrink-0" @change="onFileChange(r.id, $event)" />
                <button class="bg-green-600 text-white px-3 py-1 rounded whitespace-nowrap" @click="upload(r.id)">Upload & Send</button>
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
            <p class="text-gray-600 mt-2">Delivery Address</p>
            <p class="font-semibold">{{ invoiceRequest?.delivery_address || '-' }}</p>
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
  </div>
</template>

<style scoped>
</style>
