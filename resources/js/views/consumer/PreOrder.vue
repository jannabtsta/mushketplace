<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import axios from 'axios';
import { ProductService } from '@/service/ProductService';
import InputNumber from 'primevue/inputnumber';
import Button from 'primevue/button';
import { useToast } from 'primevue/usetoast';
import { useRouter } from 'vue-router';


const showPreOrder = ref(false);
const selectedItem = ref(null);
const orderQty = ref(5); // CHANGED: minimum is 5
const totals = ref([]);
const noteToSeller = ref('');
const deliveryInstructions = ref('');

// replaced hardcoded items with reactive items populated from totals
const items = ref([]);

// NEW: cache selling prices from item masters
const itemPriceMap = ref({});

// NEW: helper to get selling price by item id with fallback
const getSellingForId = (id, fallback = 0) => {
  const sp = itemPriceMap.value[Number(id)];
  return (Number.isFinite(sp) && sp > 0) ? Number(sp) : Number(fallback || 0);
};

// NEW: reprice cart, selection and single selected item when selling prices are ready
const repriceCartAndSelection = () => {
  cart.value = (cart.value || []).map(it => ({ ...it, price: getSellingForId(it.id, it.price) }));
  selectedCartItems.value = (selectedCartItems.value || []).map(it => ({ ...it, price: getSellingForId(it.id, it.price) }));
  if (selectedItem.value && selectedItem.value.id != null) {
    selectedItem.value = { ...selectedItem.value, price: getSellingForId(selectedItem.value.id, selectedItem.value.price) };
  }
};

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
    // NEW: reprice any existing cart/selection immediately after prices arrive
    repriceCartAndSelection();
  } catch (err) {
    console.error('Failed to load item masters', err);
  }
};

const openPreOrder = (item) => {
  selectedItem.value = item;
  orderQty.value = 5; // CHANGED: minimum is 5
  showPreOrder.value = true;
  noteToSeller.value = '';
  deliveryInstructions.value = '';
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

// NEW: payment reminder flag
const showPaymentReminder = ref(false);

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
    toast.add({ severity: 'warn', summary: 'Still no QR?', detail: 'If you have not received the QR within 10 minutes, check your spam folder.' });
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

    let itemsPayload = [];
    if (selectedCartItems.value && selectedCartItems.value.length) {
      itemsPayload = selectedCartItems.value.map(it => ({
        item_id: Number(it.id) || it.id,
        name: it.name,
        price: getSellingForId(it.id, it.price),
        quantity: Number(it.qty)
      }));
    } else {
      // CHANGED: validate minimum 5kg
      if (!selectedItem.value || !orderQty.value || orderQty.value < 5) {
        toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Minimum order is 5kg', life: 3000 });
        return;
      }
      itemsPayload = [{
        item_id: Number(selectedItem.value.id),
        name: selectedItem.value.name,
        price: getSellingForId(selectedItem.value.id, selectedItem.value.price),
        quantity: Number(orderQty.value)
      }];
    }
    const total_amount = itemsPayload.reduce((s, it) => s + (Number(it.price) * Number(it.quantity)), 0);
    const orderPayload = {
      items: itemsPayload,
      total_amount: Number(total_amount.toFixed(2)),
      // REMOVED: delivery_charge: 0, so backend uses user's delivery_fee
      payment_method: 'gcash',
      note_to_seller: noteToSeller.value,
      delivery_instructions: deliveryInstructions.value,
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

    toast.add({
      severity: 'success',
      summary: 'Request received',
      detail: 'Please wait up to 10 minutes for the QR code to arrive in your email.',
      life: 6000
    });
    showPaymentReminder.value = true; // show persistent reminder
    scheduleWaitTimeout();
    showPaymentModal.value = false;
    showPreOrder.value = false;

    // NEW: Redirect to My Orders
    setTimeout(() => {
        router.push({ name: 'myorders' });
    }, 1000);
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
  let itemsPayload = [];
  if (selectedCartItems.value && selectedCartItems.value.length) {
    itemsPayload = selectedCartItems.value.map(it => ({
      item_id: Number(it.id) || it.id,
      name: it.name,
      price: getSellingForId(it.id, it.price),
      quantity: Number(it.qty)
    }));
  } else {
    // CHANGED: validate minimum 5kg
    if (!selectedItem.value || !orderQty.value || orderQty.value < 5) {
      toast.add({ severity: 'warn', summary: 'Invalid', detail: 'Minimum order is 5kg', life: 3000 });
      return;
    }
    itemsPayload = [{
      item_id: Number(selectedItem.value.id),
      name: selectedItem.value.name,
      price: getSellingForId(selectedItem.value.id, selectedItem.value.price),
      quantity: Number(orderQty.value)
    }];
  }
  try {
    placingOrder.value = true;

    const total_amount = itemsPayload.reduce((s, it) => s + (Number(it.price) * Number(it.quantity)), 0);
    const payload = {
      items: itemsPayload,
      total_amount: Number(total_amount.toFixed(2)),
      payment_method: 'cod',
      note_to_seller: noteToSeller.value,
      delivery_instructions: deliveryInstructions.value,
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
    router.push({ name: 'myorders' });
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
  // BLOCK: cannot add items with less than 5kg stock
  if (Number(item.stock || 0) < 5) {
    toast.add({ severity: 'warn', summary: 'Insufficient stock', detail: 'Minimum order is 5kg. This item has less than 5kg available.', life: 3000 });
    return;
  }
  const id = item.id;
  const existing = cart.value.find(it => it.id === id);
  if (existing) {
    const next = Math.min((existing.qty || 0) + 1, item.stock || Infinity);
    existing.qty = Math.max(5, next); // CHANGED: ensure minimum 5
    existing.price = getSellingForId(existing.id, existing.price);
  } else {
    cart.value.push({ ...item, price: getSellingForId(id, item.price), qty: 5 }); // CHANGED: start with 5
  }
  showCart.value = true;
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
  const qty = Math.max(5, Math.min(Number(q || 5), Number(it.stock || Infinity))); // CHANGED: minimum is 5
  it.qty = qty;
};

// Open pre-order from cart line
const openFromCart = (it) => {
  selectedItem.value = { ...it };
  orderQty.value = Math.max(5, Number(it.qty || 5)); // CHANGED: ensure minimum 5
  showPreOrder.value = true;
  showCart.value = false;
};

// Open pre-order for entire cart
const openCartCheckout = () => {
  // sanitize: keep only lines with qty>=5 and stock>=5
  const lines = cart.value
    .filter(it => Number(it.stock || 0) >= 5 && Number(it.qty || 0) >= 5) // CHANGED: minimum 5
    .map(it => ({ ...it, qty: Math.max(5, Math.min(Number(it.qty || 5), Number(it.stock || 0))) })); // CHANGED: clamp to min 5
  if (lines.length === 0) {
    toast.add({ severity: 'warn', summary: 'Cart is empty', detail: 'Minimum order is 5kg per item. Add items before placing an order', life: 2500 });
    return;
  }
  selectedCartItems.value = lines.map(it => ({
    ...it,
    price: getSellingForId(it.id, it.price)
  }));
  selectedItem.value = null;
  orderQty.value = 5; // CHANGED: minimum is 5
  showCart.value = false;
  showPreOrder.value = true;
  noteToSeller.value = '';
  deliveryInstructions.value = '';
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
        price: finalPrice,
        stock: Number((total_qty || 0).toFixed(3)),
        image: t.variant_image_url || null,
        variant_image_path: t.variant_image_path || null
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

// NEW: Vehicle capacity thresholds and multipliers
const vehicleCapacities = {
  motorcycle: { max: 10, multiplier: 1, label: 'Motorcycle' },
  sedan: { max: 100, multiplier: 2, label: 'Sedan' },
  suv: { max: 250, multiplier: 2.5, label: 'SUV' },
  van: { max: 400, multiplier: 3.33, label: 'Van' }
};

// NEW: Delivery rates (will be loaded from backend)
const deliveryRates = ref({ base_rate: 49, per_km_rate: 6 });

// NEW: Load delivery rates from backend
const loadDeliveryRates = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    const res = await axios.get('http://127.0.0.1:8000/api/delivery-rates');
    if (res.data) {
      deliveryRates.value.base_rate = Number(res.data.base_rate) || 49;
      deliveryRates.value.per_km_rate = Number(res.data.per_km_rate) || 6;
    }
  } catch (e) {
    console.error('Failed to load delivery rates', e);
  }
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
const getVehicleInfo = (kg) => {
  const type = getVehicleForWeight(kg);
  return vehicleCapacities[type];
};

// NEW: Calculate estimated delivery fee based on weight
const calculateDeliveryFee = (kg) => {
  const vehicle = getVehicleInfo(kg);
  const baseRate = deliveryRates.value.base_rate;
  return baseRate * vehicle.multiplier;
};

// NEW: Computed for current order total kg
const currentOrderKg = computed(() => {
  if (selectedCartItems.value?.length) {
    return selectedCartItems.value.reduce((s, it) => s + Number(it.qty || 0), 0);
  } else if (selectedItem.value && orderQty.value) {
    return Number(orderQty.value) || 0;
  }
  return 0;
});

// NEW: Computed vehicle info for current order
const currentVehicleInfo = computed(() => getVehicleInfo(currentOrderKg.value));

// NEW: Computed delivery fee for current order
const currentDeliveryFee = computed(() => calculateDeliveryFee(currentOrderKg.value));

// NEW: cart polling timer
let cartTimer = null;
onMounted(() => {
  cartTimer = setInterval(() => {
    // refresh cart items every 30 seconds
    loadTotals();
  }, 30 * 1000); // 30s
});
onUnmounted(() => {
  if (cartTimer) clearInterval(cartTimer);
});

onMounted(async () => {
  await loadDeliveryRates(); // NEW: Load delivery rates
  await loadItemMasters();
  await loadTotals();
});

// add: polling timer
let totalsTimer = null;
onMounted(() => {
  totalsTimer = setInterval(loadTotals, 5000); // 5s
});
onUnmounted(() => {
  if (totalsTimer) clearInterval(totalsTimer);
});

const dismissPaymentReminder = () => {
  showPaymentReminder.value = false;
};

// global loading state for payment actions
const globalPayLoading = () => sending.value || placingOrder.value;

// NEW: computed property to check if order exceeds 10kg
const exceedsMotorcycleLimit = computed(() => {
  if (selectedCartItems.value?.length) {
    const total = selectedCartItems.value.reduce((s, it) => s + Number(it.qty || 0), 0);
    return total > 10;
  } else if (selectedItem.value && orderQty.value) {
    return Number(orderQty.value) > 10;
  }
  return false;
});

// NEW: computed property for cart total kg
const cartTotalKg = computed(() => {
  return cart.value.reduce((s, i) => s + Number(i.qty || 0), 0);
});

const router = useRouter();
</script>

<template>
  <div class="p-6">


  <!-- UPDATED: presentational wrapper and hero to match Dashboard visual style -->
  <div class="dashboard-wrapper p-6">
    <div class="hero-header text-center mb-8">
      <div class="hero-badge">🍄 Premium Marketplace</div>
      <h1 class="hero-title">Shop Mushketplace</h1>
      <p class="hero-subtitle">Order fresh oyster mushrooms — add to cart and checkout securely</p>
      <div class="hero-decoration"></div></div></div>

    <!-- NEW: Cart trigger -->
    <!-- CART BUTTON + MY ORDERS -->
    <div class="flex justify-end mb-6 gap-2">
      <!-- New: My Orders button using router -->
      <button
        @click="router.push({ name: 'myorders' })"
        class="px-5 py-2 rounded-xl bg-blue-500 text-white shadow hover:bg-blue-600 transition-all font-medium flex items-center gap-2"
        aria-label="My Orders"
        title="View your order history"
      >
        <i class="pi pi-list"></i>
        My Orders
      </button>

      <!-- Existing: Cart button -->
      <button
        @click="showCart = true"
        class="relative px-5 py-2 rounded-xl bg-white border border-gray-200 shadow hover:shadow-md transition-all font-medium flex items-center gap-2"
      >
        🛒 Cart
        <span
          class="bg-orange-500 text-white text-xs px-2 py-0.5 rounded-full shadow"
        >
          {{ cart.reduce((s,i)=>s + Number(i.qty||0), 0) }}
        </span>
      </button>
    </div>

<!-- PRODUCT GRID -->
 <!-- Only show items with stock >= 5kg -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
  <div
    v-for="item in items.filter(i => Number(i.stock || 0) >= 5)"  
    :key="item.id"
    class="p-5 rounded-2xl border border-gray-100 shadow-sm bg-white hover:shadow-lg transition-all"
  >
    <div class="flex justify-center mb-2">
      <img
        v-if="item.image"
        :src="item.image"
        alt="Variant Image"
        class="w-50 h-50 object-cover rounded"
      />
      <span v-else class="text-xs text-gray-400">No image</span>
    </div>
    <h2 class="text-xl font-semibold text-gray-800 mb-1">{{ item.name }}</h2>
    <p class="text-sm text-gray-500">{{ item.desc }}</p>
    <p class="mt-3 text-lg font-bold text-orange-600">
      ₱{{ item.price }}
      <span class="text-sm text-gray-500">/ kg</span>
    </p>
    <p class="text-xs text-gray-500 mt-1">{{ item.stock }}kg available</p>
    <button
      @click="addToCart(item)"
      :disabled="Number(item.stock||0) < 5"
      class="w-full mt-4 py-2.5 rounded-xl text-white font-medium shadow transition-all"
      :class="Number(item.stock||0) >= 5
              ? 'bg-orange-500 hover:bg-orange-600'
              : 'bg-gray-300 cursor-not-allowed'"
    >
      {{ Number(item.stock||0) >= 5 ? 'Add to Cart' : 'Insufficient Stock (Min 5kg)' }}
    </button>
  </div>
</div>


<!-- CART MODAL -->
<div
  v-if="showCart"
  class="fixed inset-0 bg-black bg-opacity-40 backdrop-blur-sm flex items-center justify-center z-50"
>
  <div
    class="bg-white rounded-2xl p-6 w-full max-w-xl shadow-xl relative animate-fadeIn"
  >
    <button
      @click="showCart = false"
      class="absolute top-4 right-4 text-gray-500 hover:text-black text-xl"
    >
      ✖
    </button>

    <h3 class="text-2xl font-bold text-gray-800 mb-5">My Cart</h3>

    <!-- Empty State -->
    <div v-if="cart.length === 0" class="text-gray-500 text-center py-10">
      Your cart is empty.
    </div>

    <!-- Cart Items -->
    <div v-else class="space-y-4 max-h-[50vh] overflow-auto pr-1">
      <div
        v-for="it in cart"
        :key="it.id"
        class="border border-gray-200 rounded-xl p-4 shadow-sm bg-gray-50"
      >
        <div class="flex justify-between">
          <div>
            <h4 class="font-semibold text-gray-800">{{ it.name }}</h4>
            <p class="text-xs text-gray-500">
              ₱{{ it.price }} / kg • {{ it.stock }}kg available
            </p>
          </div>

          <button
            @click="removeFromCart(it)"
            class="text-red-500 hover:text-red-700 text-sm"
          >
            Remove
          </button>
        </div>

        <!-- Qty Controls -->
        <div class="mt-3 flex items-center gap-3">
          <label class="text-sm text-gray-600">Qty (kg):</label>
          <input
            type="number"
            min="5"
            :max="it.stock"
            v-model.number="it.qty"
            @change="setCartQty(it, it.qty)"
            class="w-24 border border-gray-300 rounded-lg p-1 text-center"
          />

          <div class="ml-auto font-semibold text-gray-700">
            ₱{{ (Number(it.qty||0) * Number(it.price||0)).toFixed(2) }}
          </div>
        </div>
      </div>
    </div>

    <!-- Cart Footer -->
    <div
      v-if="cart.length"
      class="mt-5 flex justify-between items-center pt-3 border-t"
    >
      <div class="text-lg font-bold text-gray-800">
        Total:
        <span class="text-orange-600">
          ₱{{ cart.reduce((s,i)=> s + (Number(i.qty||0)*Number(i.price||0)), 0).toFixed(2) }}
        </span>
      </div>

      <div class="flex gap-2">
        <button
          class="px-4 py-2 rounded-xl bg-gray-200 hover:bg-gray-300"
          @click="showCart = false"
        >
          Close
        </button>

        <button
          class="px-4 py-2 rounded-xl bg-orange-500 hover:bg-orange-600 text-white shadow"
          @click="openCartCheckout"
        >
          Place Order
        </button>
      </div>
    </div>
  </div>
</div>


<!-- PRE-ORDER MODAL -->
<div
  v-if="showPreOrder"
  class="fixed inset-0 bg-black bg-opacity-40 backdrop-blur-sm flex items-center justify-center z-50"
>
  <div
    class="bg-white p-6 rounded-2xl shadow-xl w-[420px] relative animate-fadeIn"
  >
    <button
      @click="closePreOrder"
      class="absolute top-3 right-3 text-gray-500 hover:text-black"
    >
      ✖
    </button>

    <!-- CART SUMMARY PREORDER -->
    <template v-if="selectedCartItems.length">
      <h2 class="text-xl font-bold mb-3 text-gray-800">Order Summary</h2>

      <div class="border rounded-xl mb-4 max-h-64 overflow-auto bg-gray-50">
        <div class="grid grid-cols-12 px-3 py-2 text-xs font-semibold bg-gray-200">
          <div class="col-span-6">Item</div>
          <div class="col-span-2 text-right">Qty</div>
          <div class="col-span-2 text-right">Price</div>
          <div class="col-span-2 text-right">Total</div>
        </div>

        <div
          v-for="it in selectedCartItems"
          :key="it.id"
          class="grid grid-cols-12 px-3 py-2 border-t text-sm"
        >
          <div class="col-span-6">{{ it.name }}</div>
          <div class="col-span-2 text-right">{{ it.qty }}</div>
          <div class="col-span-2 text-right">₱{{ Number(it.price).toFixed(2) }}</div>
          <div class="col-span-2 text-right">₱{{ (it.price * it.qty).toFixed(2) }}</div>
        </div>
      </div>

      <div class="flex justify-between font-semibold text-gray-700 mb-2">
        <span>Subtotal</span>
        <span class="text-orange-600">
          ₱{{ selectedCartItems.reduce((s,it)=> s + (it.price*it.qty), 0).toFixed(2) }}
        </span>
      </div>

      <!-- NEW: Vehicle and Delivery Fee Info for Cart -->
      <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 mb-4">
        <div class="flex items-center gap-2 mb-2">
          <span class="text-lg">
            {{ currentVehicleInfo.label === 'Motorcycle' ? '🏍️' : 
               currentVehicleInfo.label === 'Sedan' ? '🚗' : 
               currentVehicleInfo.label === 'SUV' ? '🚙' : '🚐' }}
          </span>
          <div>
            <p class="text-sm font-semibold text-blue-800">{{ currentVehicleInfo.label }} Delivery</p>
            <p class="text-xs text-blue-600">Order weight: {{ currentOrderKg.toFixed(2) }}kg</p>
          </div>
        </div>
        <div class="flex justify-between text-sm">
          <span class="text-gray-600">Estimated Delivery Fee</span>
          <span class="font-semibold text-blue-700">₱{{ currentDeliveryFee.toFixed(2) }}</span>
        </div>
        <p class="text-xs text-gray-500 mt-2">
          {{ currentVehicleInfo.label }} rate: {{ (currentVehicleInfo.multiplier * 100).toFixed(0) }}% of base (₱{{ deliveryRates.base_rate }})
        </p>
      </div>

      <div class="flex justify-between font-bold text-gray-800 mb-4 border-t pt-2">
        <span>Estimated Total</span>
        <span class="text-orange-600">
          ₱{{ (selectedCartItems.reduce((s,it)=> s + (it.price*it.qty), 0) + currentDeliveryFee).toFixed(2) }}
        </span>
      </div>
    </template>

    <!-- SINGLE ITEM PREORDER -->
    <template v-else>
      <h2 class="text-xl font-bold mb-3 text-gray-800">
        Pre-Order: {{ selectedItem?.name }}
      </h2>

      <p class="text-sm text-gray-600 mb-4">{{ selectedItem?.desc }}</p>

      <label class="text-sm font-medium text-gray-700">Quantity (kg) - Minimum 5kg</label>
      <input
        type="number"
        min="5"
        v-model="orderQty"
        class="w-full border rounded-xl p-2 mb-2"
      />

      <!-- NEW: Vehicle and Delivery Fee Info for Single Item -->
      <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 mb-3">
        <div class="flex items-center gap-2 mb-2">
          <span class="text-lg">
            {{ currentVehicleInfo.label === 'Motorcycle' ? '🏍️' : 
               currentVehicleInfo.label === 'Sedan' ? '🚗' : 
               currentVehicleInfo.label === 'SUV' ? '🚙' : '🚐' }}
          </span>
          <div>
            <p class="text-sm font-semibold text-blue-800">{{ currentVehicleInfo.label }} Delivery</p>
            <p class="text-xs text-blue-600">
              {{ orderQty <= 10 ? 'Up to 10kg' : 
                 orderQty <= 100 ? '11-100kg' : 
                 orderQty <= 250 ? '101-250kg' : '251-400kg' }}
            </p>
          </div>
        </div>
        <div class="flex justify-between text-sm">
          <span class="text-gray-600">Estimated Delivery Fee</span>
          <span class="font-semibold text-blue-700">₱{{ currentDeliveryFee.toFixed(2) }}</span>
        </div>
        <p class="text-xs text-gray-500 mt-2">
          {{ currentVehicleInfo.label }} rate: {{ (currentVehicleInfo.multiplier * 100).toFixed(0) }}% of base (₱{{ deliveryRates.base_rate }})
        </p>
      </div>

      <div class="flex justify-between text-sm text-gray-600 mb-1">
        <span>Subtotal</span>
        <span>₱{{ (orderQty * selectedItem.price).toFixed(2) }}</span>
      </div>
      <div class="flex justify-between text-sm text-gray-600 mb-2">
        <span>Delivery Fee</span>
        <span>₱{{ currentDeliveryFee.toFixed(2) }}</span>
      </div>
      <p class="text-lg font-bold text-gray-800 border-t pt-2">
        Estimated Total:
        <span class="text-orange-600">
          ₱{{ (orderQty * selectedItem.price + currentDeliveryFee).toFixed(2) }}
        </span>
      </p>
    </template>

    <!-- NEW: Notes -->
    <div class="mt-4 space-y-3">
        <div>
            <label class="text-sm font-medium text-gray-700">Note to Seller (Optional)</label>
            <textarea v-model="noteToSeller" rows="2" maxlength="250" class="w-full border rounded-xl p-2" placeholder="e.g., special requests for the items"></textarea>
        </div>
        <div>
            <label class="text-sm font-medium text-gray-700">Delivery Instructions (Optional)</label>
            <textarea v-model="deliveryInstructions" rows="2" maxlength="250" class="w-full border rounded-xl p-2" placeholder="e.g., landmark, contact person"></textarea>
        </div>
    </div>

    <!-- ACTIONS -->
    <div class="flex justify-end mt-4 gap-2">
      <button class="px-4 py-2 rounded-xl bg-gray-200" @click="closePreOrder">
        Cancel
      </button>

      <button
        class="px-4 py-2 rounded-xl bg-orange-500 hover:bg-orange-600 text-white shadow"
        @click="proceedToPayment"
      >
        Continue
      </button>
    </div>
  </div>
</div></div>


<!-- PAYMENT MODAL -->
<div
  v-if="showPaymentModal"
  class="fixed inset-0 bg-black bg-opacity-40 backdrop-blur-sm flex items-center justify-center z-50"
>
  <div class="bg-white p-6 rounded-2xl shadow-xl w-[420px] relative animate-fadeIn">
    <button
      class="absolute top-3 right-3 text-gray-500 hover:text-black"
      @click="showPaymentModal = false"
    >
      ✖
    </button>

    <h3 class="text-xl font-bold mb-4 text-gray-800">Payment Method</h3>

    <div class="flex gap-3 mb-4">
      <button
        @click="selectedPayment='cash'"
        :class="selectedPayment === 'cash'
                ? 'bg-gray-800 text-white'
                : 'bg-gray-100 text-gray-700'"
        class="px-4 py-2 rounded-xl w-full"
      >
        Cash on Delivery
      </button>

      <button
        @click="selectedPayment='gcash'"
        :class="selectedPayment === 'gcash'
                ? 'bg-green-600 text-white'
                : 'bg-gray-100 text-gray-700'"
        class="px-4 py-2 rounded-xl w-full"
      >
        GCash
      </button>
    </div>

    <!-- COD -->
    <div v-if="selectedPayment === 'cash'">
      <p class="text-gray-600 mb-4">
        Please prepare the payment upon delivery.
      </p>

      <button
        class="bg-orange-500 text-white px-4 py-2 rounded-xl shadow w-full"
        :disabled="placingOrder"
        @click="confirmCodOrder"
      >
        {{ placingOrder ? 'Placing...' : 'Confirm Order' }}
      </button>
    </div>

    <!-- GCASH -->
    <div v-else>
      <p class="text-gray-600 mb-4">
        The admin will send your GCash QR to your email within 10 minutes.
      </p>

      <button
        class="bg-green-600 text-white px-4 py-2 rounded-xl shadow w-full"
        :disabled="sending"
        @click="payWithGcashRequest"
      >
        {{ sending ? 'Requesting…' : 'Receive GCash QR Code' }}
      </button>
    </div>
  </div>
</div>


<!-- Persistent 15-minute upload reminder -->
<div
  v-if="showPaymentReminder"
  class="fixed bottom-5 right-5 w-[320px] bg-white border border-orange-300 shadow-lg rounded-xl p-4 z-50 animate-fadeIn"
>
  <div class="flex justify-between items-start">
    <h4 class="text-sm font-semibold text-orange-700">Payment Reminder</h4>
    <button
      @click="dismissPaymentReminder"
      class="text-gray-500 hover:text-gray-800 text-lg leading-none"
      aria-label="Dismiss"
    >×</button>
  </div>
  <p class="text-xs text-gray-700 mt-2 leading-relaxed">
    <button
      @click="dismissPaymentReminder"
      class="text-gray-500 hover:text-gray-800 text-lg leading-none"
      aria-label="Dismiss"
    >×</button>  </p>

  <p class="text-xs text-gray-700 mt-2 leading-relaxed">
    After receiving the QR code in your email, you have
    <span class="font-semibold text-orange-600">15 minutes</span>
    to upload your proof of payment and its reference code.
  </p>  </div>



</template>

<style scoped>
/* Hero Section Wrapper */
.hero-header {
  position: relative;
  padding: 2.5rem 1rem;
  text-align: center;
  font-family: 'Poppins', sans-serif;
}

/* Badge */
.hero-badge {
  display: inline-block;
  background: linear-gradient(135deg, #d2691e, #b85815);
  color: #fff;
  padding: 0.4rem 1rem;
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 600;
  margin-bottom: 1rem;
  letter-spacing: 0.5px;
  box-shadow: 0 4px 12px rgba(210, 105, 30, 0.2);
  animation: fadeIn 0.8s ease-out;
}

/* Title */
.hero-title {
  font-family: 'Calistoga', serif;
  font-size: 2.6rem;
  font-weight: 800;
  background: linear-gradient(135deg, #7b3f00, #d2691e);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  margin-bottom: 0.5rem;
  line-height: 1.1;
  animation: slideDown 0.7s ease-out;
}

/* Subtitle */
.hero-subtitle {
  font-size: 1rem;
  color: #6b5a4a;
  font-weight: 500;
  max-width: 760px;
  margin: 0.3rem auto 1.2rem;
  line-height: 1.5;
  opacity: 0.9;
  animation: fadeIn 1.1s ease;
}

/* Decorative Line */
.hero-decoration {
  width: 70px;
  height: 4px;
  background: linear-gradient(90deg, transparent, #d2691e, transparent);
  margin: 0.6rem auto 0;
  border-radius: 3px;
  animation: glow 1.8s infinite ease-in-out;
}

/* Animations */
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(5px); }
  to { opacity: 1; transform: translateY(0); }
}

@keyframes slideDown {
  from { opacity: 0; transform: translateY(-10px); }
  to { opacity: 1; transform: translateY(0); }
}

@keyframes glow {
  0% { opacity: 0.4; }
  50% { opacity: 1; }
  100% { opacity: 0.4; }
}

@keyframes fadeIn {
  from { opacity:0; transform:translateY(6px); }
  to { opacity:1; transform:translateY(0); }
}
.animate-fadeIn { animation: fadeIn .25s ease-out; }
/* ...existing code... */
</style>
