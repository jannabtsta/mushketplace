<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { ProductService } from '@/service/ProductService';
import Dialog from 'primevue/dialog';
import InputNumber from 'primevue/inputnumber';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';


const showPreOrder = ref(false);
const selectedItem = ref(null);
const orderQty = ref(1);
const totals = ref([]);

// replaced hardcoded items with reactive items populated from totals
const items = ref([]);

// NEW: cache selling prices from item masters
const itemPriceMap = ref({});

const loadItemMasters = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.get('http://127.0.0.1:8000/api/item-masters');
    const map = {};
    (res.data || []).forEach(im => {
      map[Number(im.id)] = Number(im.selling_price);
    });
    itemPriceMap.value = map;
  } catch (err) {
    console.error('Failed to load item masters', err);
  }
};

const openPreOrder = (item) => {
  selectedItem.value = item;
  orderQty.value = 1;
  showPreOrder.value = true;
};

const closePreOrder = () => {
  showPreOrder.value = false;
  showPaymentModal.value = false;
};

// Payment modal state
const showPaymentModal = ref(false);
const selectedPayment = ref('cash'); // 'cash' or 'gcash'
const sending = ref(false);

// new: placing state for order creation
const placingOrder = ref(false);
// add: my delivery fee from user profile
const myDeliveryFee = ref(0);

// load user profile to get delivery_fee
const loadUser = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];
    const res = await axios.get('http://127.0.0.1:8000/api/user');
    myDeliveryFee.value = Number(res.data?.delivery_fee || 0);
  } catch (e) {
    myDeliveryFee.value = 0;
  }
};

const proceedToPayment = () => {
  showPaymentModal.value = true;
};

// Toast and resend/wait logic
const toast = useToast();
const waitTimer = ref(null);
const resendAvailable = ref(false);

const clearWaitTimer = () => {
  if (waitTimer.value) {
    clearTimeout(waitTimer.value);
    waitTimer.value = null;
  }
  resendAvailable.value = false;
};

const scheduleWaitTimeout = () => {
  clearWaitTimer();
  // After 10 minutes, notify the user that QR might not have arrived
  waitTimer.value = setTimeout(() => {
    resendAvailable.value = true;
    toast.add({ severity: 'warn', summary: 'Still no QR?', detail: 'If you have not received the QR within 10 minutes, check your spam folder or try "Resend QR". If problem persists contact support.' });
  }, 10 * 60 * 1000); // 10 minutes
};

const payWithGcash = async (opts = { resend: false }) => {
  // Use axios and ensure Authorization header is set from localStorage token
  try {
    sending.value = true;
    const token = localStorage.getItem('token');
    if (token) window.axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete window.axios.defaults.headers.common['Authorization'];

    const res = await window.axios.post('/api/gcash/send');
    const data = res.data;
    // Inform the user they'll receive the QR within 10 minutes
    toast.add({ severity: 'success', summary: 'QR will be sent', detail: 'Please wait up to 10 minutes for the QR code to arrive in your email.' });
    // start wait timer
    scheduleWaitTimeout();
    showPaymentModal.value = false;
    showPreOrder.value = false;
  } catch (e) {
    console.error(e);
    const msg = e.response?.data?.message || 'Failed to send GCash QR.';
    toast.add({ severity: 'error', summary: 'Send failed', detail: msg });
  } finally {
    sending.value = false;
  }
};

const resendQr = async () => {
  if (sending.value) return;
  // Call send again and restart timeout
  await payWithGcash({ resend: true });
};

const payWithGcashRequest = async () => {
  try {
    sending.value = true;
    const token = localStorage.getItem('token');
    if (token) window.axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete window.axios.defaults.headers.common['Authorization'];

    // Create order first (awaiting_payment), then request QR
    if (!selectedItem.value || !orderQty.value || orderQty.value <= 0) {
      toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Please select a quantity', life: 3000 });
      return;
    }

    const itemPayload = {
      item_id: Number(selectedItem.value.id), // ensure numeric
      name: selectedItem.value.name,
      price: selectedItem.value.price,
      quantity: Number(orderQty.value)
    };

    const total_amount = Number((selectedItem.value.price * orderQty.value).toFixed(2));
    // use user's delivery_fee
    const delivery_charge = Number(myDeliveryFee.value || 0);

    const orderPayload = {
      items: [itemPayload],
      total_amount,
      delivery_charge,
      payment_method: 'gcash'
    };

    const orderRes = await window.axios.post('http://127.0.0.1:8000/api/consumer/orders', orderPayload);
    const order = orderRes.data;
    const orderId = order?.id;

    // Now queue QR request, link order if available
    await window.axios.post('/api/gcash/request', { order_id: orderId });

    toast.add({ severity: 'success', summary: 'Request received', detail: 'Please wait up to 10 minutes for the QR code to arrive in your email.' });
    scheduleWaitTimeout();
    showPaymentModal.value = false;
    showPreOrder.value = false;
  } catch (e) {
    console.error(e);
    const msg = e.response?.data?.message || 'Failed to create order or request QR';
    toast.add({ severity: 'error', summary: 'Error', detail: msg });
  } finally {
    sending.value = false;
  }
};

// New: place COD order
const confirmCodOrder = async () => {
  if (!selectedItem.value || !orderQty.value || orderQty.value <= 0) {
    toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Please select a quantity', life: 3000 });
    return;
  }

  try {
    placingOrder.value = true;
    // prepare payload
    const itemPayload = {
      item_id: Number(selectedItem.value.id), // ensure numeric
      name: selectedItem.value.name,
      price: selectedItem.value.price,
      quantity: Number(orderQty.value)
    };

    const total_amount = Number((selectedItem.value.price * orderQty.value).toFixed(2));
    // use user's delivery_fee
    const delivery_charge = Number(myDeliveryFee.value || 0);

    const payload = {
      items: [itemPayload],
      total_amount,
      delivery_charge,
      payment_method: 'cod'
    };

    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    await axios.post('http://127.0.0.1:8000/api/consumer/orders', payload);

    toast.add({ severity: 'success', summary: 'Order placed', detail: 'Your order is now pending. Check My Orders.', life: 3000 });

    // close modals and redirect to My Orders (Active Orders)
    showPaymentModal.value = false;
    showPreOrder.value = false;

    // navigate to My Orders page so the consumer sees the new order
    window.location.href = '/myorders';
  } catch (err) {
    console.error(err);
    const msg = err.response?.data?.message || 'Failed to place order';
    toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 4000 });
  } finally {
    placingOrder.value = false;
  }
};

// load totals (same logic as AdminHome) — populates totals used in the template
const loadTotals = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.get('http://127.0.0.1:8000/api/stocks');
    totals.value = res.data.totals || [];

    // map totals to items using SELLING PRICE
    items.value = totals.value.map(t => {
      const total_qty = parseFloat(t.total_qty) || 0;
      const total_sales = parseFloat(t.total_sales) || 0;
      const derived = total_qty > 0 ? total_sales / total_qty : 0;

      const idKey = Number(t.item_id ?? 0);
      const selling = itemPriceMap.value[idKey];

      const finalPrice = Number(
        (Number.isFinite(selling) && selling > 0 ? selling : derived).toFixed(2)
      );

      return {
        id: idKey || `${t.item_name || t.item_variant}`,
        name: t.item_name || t.item_variant || '—',
        desc: t.item_variant ? `Variant: ${t.item_variant}` : (t.item_name ? '' : '—'),
        price: finalPrice, // use selling price if available
        stock: Number((total_qty || 0).toFixed(3))
      };
    });
  } catch (err) {
    console.error('Failed to load totals', err);
    // keep UX minimal — non-fatal for preorder
    if (err.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in', life: 3000 });
    }
  }
};

onMounted(() => {
  loadUser();
  loadItemMasters();
  loadTotals();
});

// add: polling timer
let totalsTimer = null;
onMounted(() => {
  totalsTimer = setInterval(loadTotals, 5000); // 5s
});
onUnmounted(() => {
  if (totalsTimer) clearInterval(totalsTimer);
});

</script>

<template>
  <div class="p-6">
    <h1 class="text-2xl font-bold mb-4">Consumer Dashboard</h1>

    

    <!-- PRODUCT CARDS (now sourced from items derived from totals) -->
    <div class="grid grid-cols-3 gap-6">
      <div v-for="item in items" :key="item.id" class="p-4 rounded-lg shadow-md bg-white">
        <h2 class="text-lg font-semibold">{{ item.name }}</h2>
        <p class="text-sm text-gray-600">{{ item.desc }}</p>
        <p class="mt-2 font-bold">₱{{ item.price }} <span class="text-sm text-gray-500">per kilogram</span></p>
        <p class="text-xs text-gray-500 mt-1">{{ item.stock }}kg available</p>

        <button
          class="w-full mt-3 bg-orange-500 hover:bg-orange-600 text-white py-2 px-4 rounded-lg"
          @click="openPreOrder(item)"
        >
          Place Order
        </button>
      </div>
    </div>

  <!-- PRE-ORDER OVERLAY -->
  <div v-if="showPreOrder" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-40">
      <div class="bg-white p-6 rounded-xl shadow-lg w-[400px] relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closePreOrder">✖</button>

        <h2 class="text-xl font-bold mb-2">Pre-Order: {{ selectedItem?.name }}</h2>
        <p class="text-sm text-gray-600 mb-4">{{ selectedItem?.desc }}</p>

        <!-- Quantity -->
        <label class="block text-sm font-medium">Quantity (kg)</label>
        <input type="number" min="1" v-model="orderQty" class="w-full border rounded p-2 mb-4" />

        <!-- Total -->
        <p class="mb-4 text-lg font-semibold">
          Total: ₱{{ orderQty * selectedItem.price }}
        </p>

        <!-- Actions -->
        <div class="flex flex-col gap-3">
          <button class="bg-orange-500 hover:bg-orange-600 text-white py-2 px-4 rounded" @click="proceedToPayment">
            Proceed to Payment
          </button>
          <a href="/myorders" class="bg-gray-200 hover:bg-gray-300 text-gray-700 text-center py-2 px-4 rounded">
            Check My Orders
          </a>
        </div>
      </div>
    </div>

  <!-- PAYMENT MODAL -->
  <div v-if="showPaymentModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white p-6 rounded-xl shadow-lg w-[420px] relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="showPaymentModal = false">✖</button>
        <h3 class="text-lg font-semibold mb-3">Choose Payment Method</h3>

        <div class="flex gap-2 mb-4">
          <button :class="selectedPayment === 'cash' ? 'bg-gray-800 text-white px-3 py-2 rounded' : 'bg-gray-100 px-3 py-2 rounded'" @click="selectedPayment = 'cash'">Cash on Delivery</button>
          <button :class="selectedPayment === 'gcash' ? 'bg-green-600 text-white px-3 py-2 rounded' : 'bg-gray-100 px-3 py-2 rounded'" @click="selectedPayment = 'gcash'">GCash</button>
        </div>

        <div v-if="selectedPayment === 'cash'">
          <p class="mb-4">You chose Cash on Delivery. Please be ready to pay the rider when your order arrives.</p>
          <div class="flex gap-3">
            <!-- wire Confirm to backend -->
            <button class="bg-orange-500 text-white px-4 py-2 rounded" :disabled="placingOrder" @click="confirmCodOrder">{{ placingOrder ? 'Placing...' : 'Confirm Order' }}</button>
            <button class="bg-gray-200 px-4 py-2 rounded" @click="showPaymentModal = false">Cancel</button>
          </div>
        </div>

            <div v-else>
              <p class="mb-4">You chose GCash. Click below to request the QR — the admin will send it to your email. Please wait up to 10 minutes.</p>
              <div class="flex gap-3">
                <button :disabled="sending" class="bg-green-600 text-white px-4 py-2 rounded" @click="(e) => { payWithGcashRequest(); }">{{ sending ? 'Requesting...' : 'Send QR to my Email' }}</button>
                <button class="bg-gray-200 px-4 py-2 rounded" @click="showPaymentModal = false">Cancel</button>
              </div>
            </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
</style>
