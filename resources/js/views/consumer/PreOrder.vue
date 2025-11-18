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

    // Build items payload: prefer cart if present, else single selected item
    let itemsPayload = [];
    if (selectedCartItems.value && selectedCartItems.value.length) {
      itemsPayload = selectedCartItems.value.map(it => ({
        item_id: Number(it.id) || it.id,
        name: it.name,
        price: Number(it.price),
        quantity: Number(it.qty)
      }));
    } else {
      if (!selectedItem.value || !orderQty.value || orderQty.value <= 0) {
        toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Please select a quantity', life: 3000 });
        return;
      }
      itemsPayload = [{
        item_id: Number(selectedItem.value.id),
        name: selectedItem.value.name,
        price: Number(selectedItem.value.price),
        quantity: Number(orderQty.value)
      }];
    }

    const total_amount = itemsPayload.reduce((s, it) => s + (Number(it.price) * Number(it.quantity)), 0);
    const orderPayload = {
      items: itemsPayload,
      total_amount: Number(total_amount.toFixed(2)),
      delivery_charge: 0,
      payment_method: 'gcash'
    };

    const orderRes = await window.axios.post('http://127.0.0.1:8000/api/consumer/orders', orderPayload);
    const orderId = orderRes.data?.id;

    // Link QR request to the order
    await window.axios.post('/api/gcash/request', { order_id: orderId });

    // remove ordered items from cart
    if (selectedCartItems.value?.length) {
      const ids = new Set(selectedCartItems.value.map(it => it.id));
      cart.value = cart.value.filter(x => !ids.has(x.id));
      selectedCartItems.value = [];
    } else if (selectedItem.value?.id != null) {
      removeFromCartById(selectedItem.value.id);
    }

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
  // Build items payload from cart or single item
  let itemsPayload = [];
  if (selectedCartItems.value && selectedCartItems.value.length) {
    itemsPayload = selectedCartItems.value.map(it => ({
      item_id: Number(it.id) || it.id,
      name: it.name,
      price: Number(it.price),
      quantity: Number(it.qty)
    }));
  } else {
    if (!selectedItem.value || !orderQty.value || orderQty.value <= 0) {
      toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Please select a quantity', life: 3000 });
      return;
    }
    itemsPayload = [{
      item_id: Number(selectedItem.value.id),
      name: selectedItem.value.name,
      price: Number(selectedItem.value.price),
      quantity: Number(orderQty.value)
    }];
  }

  try {
    placingOrder.value = true;

    const total_amount = itemsPayload.reduce((s, it) => s + (Number(it.price) * Number(it.quantity)), 0);
    const payload = {
      items: itemsPayload,
      total_amount: Number(total_amount.toFixed(2)),
      delivery_charge: 0,
      payment_method: 'cod'
    };

    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    await axios.post('http://127.0.0.1:8000/api/consumer/orders', payload);

    // remove ordered items from cart
    if (selectedCartItems.value?.length) {
      const ids = new Set(selectedCartItems.value.map(it => it.id));
      cart.value = cart.value.filter(x => !ids.has(x.id));
      selectedCartItems.value = [];
    } else if (selectedItem.value?.id != null) {
      removeFromCartById(selectedItem.value.id);
    }

    toast.add({ severity: 'success', summary: 'Order placed', detail: 'Your order is now pending. Check My Orders.', life: 3000 });
    showPaymentModal.value = false;
    showPreOrder.value = false;
    window.location.href = '/consumer/myorders';
  } catch (err) {
    console.error(err);
    const msg = err.response?.data?.message || 'Failed to place order';
    toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 4000 });
  } finally {
    placingOrder.value = false;
  }
};

// NEW: cart state
const cart = ref([]); // [{ id, name, price, stock, qty }]
const showCart = ref(false);

// NEW: array of items to checkout (cart-level)
const selectedCartItems = ref([]);

// Add item to cart (increments qty by 1 or adds new) with 0kg guard
const addToCart = (item) => {
  // BLOCK: cannot add items with 0kg stock
  if (!item || Number(item.stock || 0) <= 0) {
    toast.add({ severity: 'warn', summary: 'Out of stock', detail: 'This item has 0kg available', life: 2500 });
    return;
  }
  const id = item.id;
  const existing = cart.value.find(it => it.id === id);
  if (existing) {
    const next = Math.min((existing.qty || 0) + 1, item.stock || Infinity);
    existing.qty = next;
  } else {
    cart.value.push({ ...item, qty: 1 });
  }
  showCart.value = true; // open cart on first add
};

// Remove item from cart
const removeFromCart = (it) => {
  cart.value = cart.value.filter(x => x.id !== it.id);
};
const removeFromCartById = (id) => {
  cart.value = cart.value.filter(x => x.id !== id);
};

// Clamp and set qty
const setCartQty = (it, q) => {
  const qty = Math.max(1, Math.min(Number(q || 1), Number(it.stock || Infinity)));
  it.qty = qty;
};

// Open pre-order from cart line
const openFromCart = (it) => {
  selectedItem.value = { ...it };
  orderQty.value = Number(it.qty || 1);
  showPreOrder.value = true;
  showCart.value = false;
};

// Open pre-order for entire cart
const openCartCheckout = () => {
  // sanitize: keep only lines with qty>0 and stock>0
  const lines = cart.value
    .filter(it => Number(it.stock || 0) > 0 && Number(it.qty || 0) > 0)
    .map(it => ({ ...it, qty: Math.min(Number(it.qty || 1), Number(it.stock || 0)) }));
  if (lines.length === 0) {
    toast.add({ severity: 'warn', summary: 'Cart is empty', detail: 'Add items before placing an order', life: 2500 });
    return;
  }
  selectedCartItems.value = lines;
  // clear single-item selection
  selectedItem.value = null;
  orderQty.value = 1;
  showCart.value = false;
  showPreOrder.value = true;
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
  // ...existing code...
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

    <!-- NEW: Cart trigger -->
    <div class="flex justify-end mb-4">
      <button class="px-4 py-2 rounded bg-gray-200 hover:bg-gray-300"
              @click="showCart = true">
        Cart ({{ cart.reduce((s,i)=>s + Number(i.qty||0), 0) }})
      </button>
    </div>

    <!-- PRODUCT CARDS (now sourced from items derived from totals) -->
    <div class="grid grid-cols-3 gap-6">
      <div v-for="item in items" :key="item.id" class="p-4 rounded-lg shadow-md bg-white">
        <h2 class="text-lg font-semibold">{{ item.name }}</h2>
        <p class="text-sm text-gray-600">{{ item.desc }}</p>
        <p class="mt-2 font-bold">₱{{ item.price }} <span class="text-sm text-gray-500">per kilogram</span></p>
        <p class="text-xs text-gray-500 mt-1">{{ item.stock }}kg available</p>

        <!-- CHANGED: Add to Cart instead of Place Order -->
        <!-- CHANGED: disable add to cart for 0kg -->
        <button
          class="w-full mt-3 text-white py-2 px-4 rounded-lg"
          :class="Number(item.stock||0) > 0 ? 'bg-orange-500 hover:bg-orange-600' : 'bg-gray-400 cursor-not-allowed'"
          :disabled="Number(item.stock||0) <= 0"
          @click="addToCart(item)"
        >
          {{ Number(item.stock||0) > 0 ? 'Add to Cart' : 'Out of Stock' }}
        </button>
      </div>
    </div>

    <!-- NEW: Cart Modal -->
    <div v-if="showCart" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white p-6 rounded-lg shadow-lg w-full max-w-xl relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="showCart = false">✖</button>
        <h3 class="text-xl font-bold mb-4">My Cart</h3>

        <div v-if="cart.length === 0" class="text-gray-500 py-6 text-center">
          Your cart is empty.
        </div>

        <div v-else class="space-y-3 max-h-[50vh] overflow-auto">
          <div v-for="it in cart" :key="it.id" class="border rounded p-3">
            <div class="flex justify-between items-center">
              <div>
                <div class="font-semibold">{{ it.name }}</div>
                <div class="text-xs text-gray-500">₱{{ it.price }} per kg • {{ it.stock }}kg available</div>
              </div>
              <button class="text-red-600 text-sm" @click="removeFromCart(it)">Remove</button>
            </div>
            <div class="mt-2 flex items-center gap-2">
              <label class="text-sm text-gray-600">Qty (kg):</label>
              <input type="number" min="1" :max="it.stock" v-model.number="it.qty" @change="setCartQty(it, it.qty)" class="w-24 border rounded p-1" />
              <div class="ml-auto font-semibold">Line Total: ₱{{ (Number(it.qty||0) * Number(it.price||0)).toFixed(2) }}</div>
            </div>
          </div>
        </div>

        <div class="mt-4 flex justify-between items-center" v-if="cart.length">
          <div class="font-bold">Cart Total: ₱{{ cart.reduce((s,i)=> s + (Number(i.qty||0)*Number(i.price||0)), 0).toFixed(2) }}</div>
          <div class="flex gap-2">
            <button class="bg-gray-200 px-4 py-2 rounded" @click="showCart = false">Close</button>
            <!-- NEW: cart-level Place Order -->
            <button class="bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded"
                    @click="openCartCheckout">
              Place Order
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- PRE-ORDER OVERLAY (unchanged, but opened from cart) -->
    <div v-if="showPreOrder" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-40">
      <div class="bg-white p-6 rounded-xl shadow-lg w-[420px] relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closePreOrder">✖</button>

        <!-- NEW: show cart summary when checking out entire cart -->
        <template v-if="selectedCartItems.length">
          <h2 class="text-xl font-bold mb-2">Pre-Order: Cart</h2>
          <div class="border rounded mb-4 max-h-64 overflow-auto">
            <div class="grid grid-cols-12 bg-gray-50 px-3 py-2 text-xs font-semibold">
              <div class="col-span-6">Item</div>
              <div class="col-span-2 text-right">Qty</div>
              <div class="col-span-2 text-right">Price</div>
              <div class="col-span-2 text-right">Total</div>
            </div>
            <div v-for="it in selectedCartItems" :key="it.id" class="grid grid-cols-12 px-3 py-2 text-sm border-t">
              <div class="col-span-6">{{ it.name }}</div>
              <div class="col-span-2 text-right">{{ it.qty }}</div>
              <div class="col-span-2 text-right">₱{{ Number(it.price).toFixed(2) }}</div>
              <div class="col-span-2 text-right">₱{{ (Number(it.price)*Number(it.qty)).toFixed(2) }}</div>
            </div>
          </div>
          <div class="flex justify-between font-semibold mb-4">
            <span>Grand Total</span>
            <span>₱{{ selectedCartItems.reduce((s,it)=> s + (Number(it.price)*Number(it.qty)), 0).toFixed(2) }}</span>
          </div>
        </template>

        <!-- Single-item pre-order (fallback) -->
        <template v-else>
          <h2 class="text-xl font-bold mb-2">Pre-Order: {{ selectedItem?.name }}</h2>
          <p class="text-sm text-gray-600 mb-4">{{ selectedItem?.desc }}</p>
          <label class="block text-sm font-medium">Quantity (kg)</label>
          <input type="number" min="1" v-model="orderQty" class="w-full border rounded p-2 mb-4" />
          <p class="mb-4 text-lg font-semibold">Total: ₱{{ orderQty * selectedItem.price }}</p>
        </template>

        <!-- Actions -->
        <div class="flex justify-end gap-3">
          <button class="bg-gray-200 px-4 py-2 rounded" @click="closePreOrder">Close</button>
          <button class="bg-orange-500 hover:bg-orange-600 text-white px-4 py-2 rounded" @click="proceedToPayment">
            Place Order
          </button>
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
