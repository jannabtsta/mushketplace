<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import Rating from 'primevue/rating'; // NEW: Import Rating component
import { useRouter } from 'vue-router';

const router = useRouter();
const toast = useToast();
const orders = ref([]);
const loading = ref(false);
const showProofDialog = ref(false);
const selectedOrder = ref(null);
const proofFile = ref(null); // UNUSED after change
const proofFiles = ref([]);  // NEW: multiple files
const proofReference = ref(''); // NEW: store user-entered reference
const uploading = ref(false);
const showInvoiceDialog = ref(false);
const invoiceOrder = ref(null);
const showRefundDialog = ref(false);
const refundOrder = ref(null);
const refundReason = ref('');
const refundFiles = ref([]);
const requestingRefund = ref(false);
// NEW: Feedback state
const showFeedbackDialog = ref(false);
const feedbackOrder = ref(null);
const feedbackRating = ref(0);
const feedbackComment = ref('');
const feedbackFiles = ref([]); // NEW
const submittingFeedback = ref(false);

// NEW: proof viewer state
const showProofViewerDialog = ref(false);
const proofUrl = ref(null);

const openChat = (order) => {
  // CHANGED: Pass full order object to avoid fetching details again
  window.dispatchEvent(new CustomEvent('open-chat', { detail: { order: order } }));
};

let pollInterval = null;
let nowTimer = null;
const now = ref(Date.now());

// NEW: remaining time formatter for GCash expiry countdown
const getRemainingTime = (order) => {
  const exp = order?.payment_expiry ? new Date(order.payment_expiry).getTime() : null;
  if (!exp || !Number.isFinite(exp)) return '—';
  const diff = exp - now.value;
  if (diff <= 0) return 'Expired';
  const mins = Math.floor(diff / 60000);
  const secs = Math.floor((diff % 60000) / 1000);
  return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
};

const activeTab = ref('active');

// map of item_id -> selling_price
const itemPriceMap = ref({});

const loadOrders = async (showLoadingSpinner = true) => {
  try {
    if (showLoadingSpinner) {
      loading.value = true;
    }
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    
    const res = await axios.get('http://127.0.0.1:8000/api/consumer/orders');
    orders.value = res.data;
  } catch (e) {
    console.error(e);
    if (showLoadingSpinner) {
      toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load orders', life: 3000 });
    }
  } finally {
    if (showLoadingSpinner) {
      loading.value = false;
    }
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
      const id = Number(im.id);
      const sp = Number(im.selling_price);
      if (Number.isFinite(id) && Number.isFinite(sp)) map[id] = sp;
    });
    itemPriceMap.value = map;
  } catch (e) {
    // silent fail; fallback to item.price from order
    console.error('Failed to load item-masters', e);
  }
};

// pick selling price if available; fallback to order item price
const getSellingPriceForItem = (it) => {
  const id = Number(it?.item_id ?? it?.id);
  const sp = itemPriceMap.value[id];
  const fallback = parseFloat(it?.price || 0);
  return (Number.isFinite(sp) && sp > 0) ? sp : fallback;
};

const ACTIVE_STATUSES = [
  'pending',
  'awaiting_payment',
  'awaiting_verification',
  'paid',
  'assigned',
  'accepted',
  'packed',
  'out_for_delivery',
  'dropped_off',
  'not_delivered',
  'delivery_failed' // NEW: keep failed deliveries in Active tab
];

const getStatusColor = (status) => {
  const colors = {
    pending: 'bg-yellow-500',
    awaiting_payment: 'bg-orange-500',
    awaiting_verification: 'bg-indigo-500',
    paid: 'bg-green-600',
    assigned: 'bg-blue-500',
    accepted: 'bg-blue-600',
    packed: 'bg-teal-600',
    out_for_delivery: 'bg-cyan-600',
    dropped_off: 'bg-cyan-600', // same color as out_for_delivery
    not_delivered: 'bg-gray-600',
    delivered: 'bg-gray-500',
    cancelled: 'bg-red-500',
    refund_pending: 'bg-purple-600',
    refund_approved: 'bg-emerald-600',
    refund_denied: 'bg-red-700'
  };
  return colors[status] || 'bg-gray-400';
};

// NEW: transform status for consumer display
const getStatusDisplayText = (status) => {
  // Map 'dropped_off' to 'out for delivery' for consumer view
  if (status === 'dropped_off') return 'OUT FOR DELIVERY';
  return (status || '').replace('_', ' ').toUpperCase();
};

// NEW: Status descriptions
const getStatusDescription = (status) => {
    const s = (status || '').toLowerCase();
    const map = {
        pending: 'Order placed, waiting for admin processing.',
        awaiting_payment: 'Waiting for you to upload proof of payment.',
        awaiting_verification: 'Payment proof uploaded, waiting for admin verification.',
        paid: 'Payment verified. Order is being prepared.',
        assigned: 'Rider assigned. Waiting for rider acceptance.',
        accepted: 'Rider accepted. Order is being prepared for pickup.',
        packed: 'Order packed and ready for rider pickup.',
        out_for_delivery: 'Rider has picked up the order and is on the way.',
        dropped_off: 'Rider has arrived at your location.',
        delivered: 'Order successfully delivered.',
        delivery_failed: 'Delivery attempt failed (e.g. unreachable).',
        cancelled: 'Order has been cancelled.',
        refund_pending: 'Refund request is under review.',
        refund_approved: 'Refund request approved.',
        refund_denied: 'Refund request denied.',
        not_delivered: 'Delivery marked as unsuccessful by rider.'
    };
    return map[s] || 'No description available.';
};

// NEW: Show description on click (for mobile)
const showStatusInfo = (status) => {
    const desc = getStatusDescription(status);
    toast.add({ severity: 'info', summary: 'Status Info', detail: desc, life: 3000 });
};

const filteredOrders = () => {
  switch (activeTab.value) {
    case 'active':
      // Include refund pending orders in Active
      return orders.value.filter(
        o => ACTIVE_STATUSES.includes(o.status) || o.refund_status === 'pending'
      );
    case 'completed':
      // CHANGED: include both delivered and cancelled
      return orders.value.filter(o => ['delivered', 'cancelled'].includes(o.status));
    default:
      return orders.value;
  }
};

const openProofDialog = (order) => {
  selectedOrder.value = order;
  showProofDialog.value = true;
};

const handleFileUpload = (event) => {
  // CHANGED: support multiple
  const list = Array.from(event.target.files || []);
  proofFiles.value = list;
  proofFile.value = list[0] || null;
};

// NEW: keep only digits in proof reference as user types
const onProofReferenceInput = (e) => {
  // sanitize input to digits only
  const cleaned = String(e.target.value || '').replace(/\D+/g, '');
  proofReference.value = cleaned;
};

// NEW: validator for proof reference
const isProofReferenceValid = () => {
  return /^\d+$/.test(String(proofReference.value || '').trim());
};

const uploadProof = async () => {
  if (!proofFiles.value.length) {
    toast.add({ severity: 'warn', summary: 'Warning', detail: 'Please select at least one proof image', life: 3000 });
    return;
  }
  if (!proofReference.value || !proofReference.value.trim()) {
    toast.add({ severity: 'warn', summary: 'Reference required', detail: 'Please enter the payment reference number', life: 3000 });
    return;
  }
  // NEW: ensure reference contains only digits
  if (!isProofReferenceValid()) {
    toast.add({ severity: 'warn', summary: 'Invalid Reference', detail: 'Reference must contain digits only', life: 3000 });
    return;
  }

  try {
    uploading.value = true;
    const formData = new FormData();
    proofFiles.value.forEach(f => formData.append('proof_of_payment[]', f)); // CHANGED
    formData.append('order_id', selectedOrder.value.id);
    formData.append('reference', proofReference.value.trim());

    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;

    await axios.post('http://127.0.0.1:8000/api/consumer/upload-proof', formData, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });

    toast.add({ severity: 'success', summary: 'Success', detail: 'Proof(s) uploaded', life: 3000 });
    showProofDialog.value = false;
    proofFiles.value = [];
    proofReference.value = '';
    await loadOrders();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to upload proof', life: 3000 });
  } finally {
    uploading.value = false;
  }
};

const openInvoice = (order) => {
  invoiceOrder.value = order;
  showInvoiceDialog.value = true;
};

const closeInvoice = () => {
  showInvoiceDialog.value = false;
  invoiceOrder.value = null;
};

const orderSubtotal = (order) => {
  if (!order?.items?.length) return 0;
  return order.items.reduce((sum, it) => sum + (getSellingPriceForItem(it) * Number(it.quantity || 0)), 0);
};

const getDeliveryCharge = (order) => {
  const v =
    order?.delivery_charge ??
    order?.user_delivery_fee ??
    order?.consumer?.delivery_fee ??
    0;
  return parseFloat(v) || 0;
};

// NEW: compute total kg
const totalKgFromItems = (order) => {
  const items = order?.items || [];
  return items.reduce((kg, it) => kg + Number(it.quantity || 0), 0);
};
// NEW: overweight fee
const getOverweightFee = (order) => {
  const kg = totalKgFromItems(order);
  const over = Math.max(0, kg - 10);
  return over * 10;
};

const grandTotal = (order) => {
  const delivery = getDeliveryCharge(order);
  const qualityFee = parseFloat(order?.quality_fee || 0);
  const subtotal = orderSubtotal(order);
  const applies = !!order?.quality_fee_applies || (String(order?.status||'').toLowerCase()==='delivery_failed');
  // NEW: overweight fee
  const overweight = getOverweightFee(order);

  if (applies) {
    const pm = String(order?.payment_method || '').toLowerCase();
    return pm === 'cod'
      ? subtotal + delivery + qualityFee + overweight
      : delivery + qualityFee + overweight;
  }

  return subtotal + delivery + overweight;
};

const printInvoice = () => {
  window.print();
};

const canRefund = (o) => {
  if (!o || o.status !== 'delivered' || o.refund_status) return false;
  return !refundWindowExpired(o);
};
// NEW: refund window helper (3 days from ordered date)
const refundWindowStart = (o) => {
  // Prefer proof_of_delivery_uploaded_at, then updated_at (delivered/dropped_off), fallback to created_at
  const src = o?.proof_of_delivery_uploaded_at || o?.updated_at || o?.created_at;
  const t = src ? new Date(src).getTime() : null;
  return Number.isFinite(t) ? t : null;
};
const refundWindowExpired = (o) => {
  const start = refundWindowStart(o);
  if (start == null) return true;
  const diffMs = now.value - start;
  return diffMs > 3 * 24 * 60 * 60 * 1000; // >3 days
};

const openRefund = (o) => {
  refundOrder.value = o;
  refundReason.value = '';
  refundFiles.value = [];
  showRefundDialog.value = true;
};

// REPLACED: original handleRefundFiles (overwrite) with append logic
const appendRefundFiles = (e) => {
  const picked = Array.from(e.target.files || []);
  picked.forEach(f => {
    // avoid duplicates by name + size
    if (!refundFiles.value.some(x => x.name === f.name && x.size === f.size)) {
      refundFiles.value.push(f);
    }
  });
  // reset input so same file can be picked again if needed
  e.target.value = '';
};

// OPTIONAL: allow removing a single file
const removeRefundFile = (idx) => {
  refundFiles.value.splice(idx, 1);
};

const submitRefund = async () => {
  if (!refundOrder.value) return;
  if (!refundReason.value.trim()) {
    toast.add({ severity: 'warn', summary: 'Reason required', detail: 'Enter a refund reason', life: 2500 });
    return;
  }
  requestingRefund.value = true;
  try {
    const fd = new FormData();
    fd.append('reason', refundReason.value.trim());
    refundFiles.value.forEach(f => fd.append('evidence[]', f));
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    const res = await axios.post(`http://127.0.0.1:8000/api/consumer/orders/${refundOrder.value.id}/refund`, fd);
    toast.add({ severity: 'success', summary: 'Refund Requested', detail: `Order #${refundOrder.value.id} submitted`, life: 3000 });
    showRefundDialog.value = false;
    await loadOrders();
  } catch (e) {
    console.error(e);
    const errMsg = e.response?.data?.message || e.response?.data?.errors?.reason?.[0] || 'Failed to submit refund';
    toast.add({ severity: 'error', summary: 'Error', detail: errMsg, life: 3000 });
  } finally {
    requestingRefund.value = false;
  }
};

const evidenceUrl = (p) => {
  if (!p) return '';
  if (/^https?:\/\//i.test(p)) return p;
  // legacy stored: storage/refund_evidence/...
  if (p.startsWith('storage/')) return `http://127.0.0.1:8000/${p}`;
  // new stored: refund_evidence/...
  if (p.startsWith('refund_evidence/')) return `http://127.0.0.1:8000/storage/${p}`;
  // NEW: feedback_images stored on public disk
  if (p.startsWith('feedback_images/')) return `http://127.0.0.1:8000/storage/${p}`;
  return `http://127.0.0.1:8000/${p.replace(/^\/+/, '')}`;
};

// NEW: Feedback methods
const openFeedback = (order) => {
  feedbackOrder.value = order;
  // Pre-fill if data exists on order object
  feedbackRating.value = Number(order.rating || 0); // CHANGED: Ensure number type
  feedbackComment.value = order.feedback_comment || '';
  feedbackFiles.value = []; // Reset files on open
  showFeedbackDialog.value = true;
};

const setRating = (r) => {
  feedbackRating.value = r;
};

const appendFeedbackFiles = (e) => {
  const picked = Array.from(e.target.files || []);
  picked.forEach(f => {
    if (!feedbackFiles.value.some(x => x.name === f.name && x.size === f.size)) {
      feedbackFiles.value.push(f);
    }
  });
  e.target.value = '';
};

const removeFeedbackFile = (idx) => {
  feedbackFiles.value.splice(idx, 1);
};

const submitFeedback = async () => {
  if (!feedbackRating.value) {
    toast.add({ severity: 'warn', summary: 'Rating required', detail: 'Please select a star rating', life: 3000 });
    return;
  }
  submittingFeedback.value = true;
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    
    // CHANGED: Use FormData for file upload
    const fd = new FormData();
    fd.append('rating', feedbackRating.value);
    if (feedbackComment.value) fd.append('comment', feedbackComment.value);
    feedbackFiles.value.forEach(f => fd.append('images[]', f));

    await axios.post(`http://127.0.0.1:8000/api/consumer/orders/${feedbackOrder.value.id}/feedback`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' }
    });
    
    toast.add({ severity: 'success', summary: 'Thank you!', detail: 'Feedback submitted successfully', life: 3000 });
    showFeedbackDialog.value = false;
    await loadOrders(); 
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to submit feedback', life: 3000 });
  } finally {
    submittingFeedback.value = false;
  }
};

// NEW: Copy to clipboard helper
const copyToClipboard = async (text) => {
  if (!text) return;
  try {
    await navigator.clipboard.writeText(text);
    toast.add({ severity: 'info', summary: 'Copied', detail: 'Contact number copied to clipboard', life: 2000 });
  } catch (err) {
    console.error('Failed to copy:', err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to copy to clipboard', life: 2000 });
  }
};

// Add tel link helper
const telHref = (num) => {
  if (!num) return '';
  const cleaned = String(num).replace(/[^\d+]/g, '');
  return `tel:${cleaned}`;
};

const globalLoading = () => uploading.value || requestingRefund.value || submittingFeedback.value;

// NEW: view/close proof functions
const viewProof = (url) => {
  if (!url) return;
  proofUrl.value = url;
  showProofViewerDialog.value = true;
};
const closeProof = () => {
  showProofViewerDialog.value = false;
  proofUrl.value = null;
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

onMounted(() => {
  loadOrders();
  loadItemMasters();

  // Poll backend for fresh orders (includes payment_expiry) every 5s
  pollInterval = setInterval(() => {
    loadOrders(false).catch(()=>{/* silent */});
  }, 5000);

  // Maintain a single reactive clock — avoids cloning orders and visual blinking
  nowTimer = setInterval(() => { now.value = Date.now(); }, 1000);
});

onUnmounted(() => {
  if (nowTimer) clearInterval(nowTimer);
  if (pollInterval) clearInterval(pollInterval);
});
</script>

<template>
  <div class="p-6 max-w-6xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <div class="flex justify-between items-center mb-6">
      <h2 class="text-2xl font-bold text-gray-800">My Orders</h2>
      <!-- New: Go to Pre-Order button -->
      <button
        @click="router.push({ name: 'preorder' })"
        class="px-4 py-2 rounded-xl bg-blue-500 text-white shadow hover:bg-blue-600 transition-all font-medium flex items-center gap-2"
        aria-label="Shop Mushketplace"
        title="Go to Pre-Order"
      >
        <i class="pi pi-shopping-cart"></i>
        Shop Mushketplace
      </button>
    </div>
    
    <!-- Tabs -->
    <div class="flex gap-2 mb-6 border-b">
      <button @click="activeTab = 'active'" :class="['px-4 py-2 font-semibold', activeTab === 'active' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Active Orders
      </button>
      <button @click="activeTab = 'completed'" :class="['px-4 py-2 font-semibold', activeTab === 'completed' ? 'border-b-2 border-blue-600 text-blue-600' : 'text-gray-600']">
        Completed
      </button>
      <!-- REMOVED: Cancelled tab button -->
    </div>
    
    <div v-if="loading" class="text-center py-8">Loading...</div>
    
    <div v-else-if="filteredOrders().length === 0" class="text-center py-8 text-gray-500">
      No orders in this category
    </div>
    
    <div v-else class="space-y-4">
      <div v-for="order in filteredOrders()" :key="order.id" class="border rounded-lg p-4 shadow-sm">
        <div class="flex justify-between items-start mb-3">
          <div>
            <h3 class="font-bold text-lg">Order #{{ order.id }}</h3>
            <p class="text-sm text-gray-600">{{ new Date(order.created_at).toLocaleString() }}</p>
          </div>
          <div class="flex items-center gap-2">
            <button class="px-3 py-1 rounded border text-sm" @click="openInvoice(order)">View Invoice</button>
             <button
              class="px-2 py-1 rounded border text-xs bg-blue-500 text-white hover:bg-blue-600 flex items-center gap-1"
              @click="openChat(order)"
            >
              <i class="pi pi-comments text-[10px]"></i> Chat
            </button>
            <!-- NEW: Feedback Button -->
            <button
              v-if="order.status === 'delivered'"
              class="px-3 py-1 rounded border text-sm bg-yellow-500 text-white hover:bg-yellow-600"
              @click="openFeedback(order)"
            >
              {{ order.rating ? 'Edit Feedback' : 'Rate Order' }}
            </button>

            <button
              v-if="canRefund(order) || refundWindowExpired(order)"
              class="px-3 py-1 rounded border text-sm bg-red-600 text-white hover:bg-red-700 disabled:bg-gray-400 disabled:cursor-not-allowed"
              :disabled="refundWindowExpired(order)"
              @click="openRefund(order)"
            >
              {{ refundWindowExpired(order) ? 'Revert Window Expired' : 'Revert Order Request' }}
            </button>
            <p v-if="refundWindowExpired(order)" class="text-[11px] text-gray-500">Revert is allowed within 3 days after drop-off.</p>

            <div class="flex items-center gap-2">
                <span :class="['px-3 py-1 rounded-full text-white text-sm', getStatusColor(order.status)]">
                  {{ getStatusDisplayText(order.status) }}
                </span>
                <i 
                    class="pi pi-info-circle text-gray-400 cursor-pointer hover:text-gray-600" 
                    v-tooltip.top="getStatusDescription(order.status)"
                    @click="showStatusInfo(order.status)"
                ></i>
            </div>
          </div>
        </div>
        
        <div class="grid grid-cols-2 gap-4 mb-3">
          <div>
            <p class="text-sm text-gray-600">Payment Method</p>
            <p class="font-semibold">{{ order.payment_method.toUpperCase() }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Total Amount</p>
            <p class="font-semibold">₱{{ parseFloat(order.total_amount).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Delivery Charge</p>
            <p class="font-semibold">₱{{ getDeliveryCharge(order).toFixed(2) }}</p>
          </div>
          <div>
            <p class="text-sm text-gray-600">Grand Total</p>
            <!-- CHANGED: reflect delivery_failed rules -->
            <p class="font-bold text-lg">₱{{ grandTotal(order).toFixed(2) }}</p>
          </div>
        </div>
        
        <div v-if="order.status === 'awaiting_payment' && order.payment_method === 'gcash'" class="bg-orange-50 p-3 rounded mb-3">
          <!-- NEW: rejection banner -->
          <div v-if="order.proof_reference === 'REJECTED'" class="mb-2 p-2 rounded bg-red-100 border border-red-300 text-red-800 text-sm">
            The payment proof was rejected, please upload another payment proof.
          </div>

          <p class="text-sm font-semibold text-orange-800 mb-2">
            ⏰ Time remaining: {{ getRemainingTime(order) }}
          </p>
          <p class="text-xs text-orange-700">Please complete payment within 15 minutes or your order will be cancelled.</p>
          
          <div v-if="order.qr_code_url" class="mt-3">
            <p class="text-sm font-semibold mb-2">Scan QR Code to Pay:</p>
            <img :src="order.qr_code_url" alt="GCash QR Code" class="w-48 h-48 border rounded" />
          </div>
          
          <button 
            @click="openProofDialog(order)" 
            :disabled="!order.payment_expiry"
            :class="[
                !order.payment_expiry ? 'bg-gray-400 cursor-not-allowed' : 'bg-green-600 hover:bg-green-700',
                'mt-3 text-white px-4 py-2 rounded transition-colors'
            ]"
          >
            {{ !order.payment_expiry ? 'Waiting for QR...' : 'Upload Proof of Payment' }}
          </button>
        </div>
        
        <!-- NEW: show that proof was uploaded and waiting for admin verification -->
        <div v-if="order.status === 'awaiting_verification' && order.payment_method === 'gcash'" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-2">⏳ Proof uploaded — awaiting admin verification</p>
          <p class="text-xs text-blue-700 mb-2">Your proof of payment was uploaded and is pending verification by an admin.</p>
          <div v-if="order.proof_of_payment_path" class="mt-2">
      
            <img v-if="order.proof_of_payment_path" :src="order.proof_of_payment_path" alt="proof" class="w-40 h-40 object-cover border rounded mt-2" />
            <!-- NEW: open viewer -->
            <button class="mt-2 px-3 py-1 rounded border text-sm bg-blue-500 text-white hover:bg-blue-600"
                    @click="viewProof(order.proof_of_payment_path)">
              View Payment Proof Image
            </button>
          </div>
          <div v-if="order.proof_reference" class="mt-2 text-sm">
            <span class="font-semibold">Reference:</span> {{ order.proof_reference }}
          </div>
        </div>
        
        <!-- NEW: Delivery Failed Notice -->
        <div v-if="order.status === 'delivery_failed'" class="bg-red-50 p-3 rounded mb-3 border border-red-200">
          <p class="text-sm font-semibold text-red-800 mb-1">Delivery Attempt Failed</p>
          <p class="text-sm text-red-700">
            Order will be delivered again. Please wait to receive it or contact the rider.
          </p>
          <div v-if="order.rider" class="mt-2 text-sm">
            Rider Contact:
            <a :href="telHref(order.rider.contact)" class="font-semibold text-blue-600 hover:underline">{{ order.rider.contact }}</a>
            <button
              class="ml-2 text-xs px-2 py-0.5 border rounded hover:bg-gray-50"
              title="Copy to clipboard"
              @click="copyToClipboard(order.rider.contact)"
            >
              Copy
            </button>
          </div>
        </div>

        <!-- CHANGED: Show rider info if rider is present (regardless of status) -->
        <div v-if="order.rider" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">🚴 Rider Assigned</p>
          <p class="text-sm">
            {{ order.rider.name }} -
            <!-- CHANGED: clickable tel link + quick copy button -->
            <a
              :href="telHref(order.rider.contact)"
              class="text-blue-600 hover:underline hover:text-blue-800 mr-2"
              title="Call"
            >
              {{ order.rider.contact }}
            </a>
            <button
              class="text-xs px-2 py-0.5 border rounded hover:bg-gray-50"
              title="Copy to clipboard"
              @click="copyToClipboard(order.rider.contact)"
            >
              Copy
            </button>
          </p>
          <p class="text-xs text-blue-700">Vehicle: {{ order.rider.vehicle_type }}</p>
        </div>
        
        <div v-if="order.payment_method === 'cod' && order.status === 'pending'" class="bg-blue-50 p-3 rounded mb-3">
          <p class="text-sm font-semibold text-blue-800 mb-1">💵 Cash on Delivery</p>
          <p class="text-xs text-blue-700">Your order is being processed. Payment will be collected upon delivery.</p>
        </div>
        
        <!-- NEW: Display notes -->
        <div v-if="order.note_to_seller" class="bg-gray-50 p-2 rounded border border-gray-100 mb-2">
            <p class="text-xs font-semibold text-gray-800">Note to Seller:</p>
            <p class="text-sm text-gray-900">{{ order.note_to_seller }}</p>
        </div>
        <div v-if="order.delivery_instructions" class="bg-blue-50 p-2 rounded border border-blue-100 mb-2">
            <p class="text-xs font-semibold text-blue-800">Delivery Instructions:</p>
            <p class="text-sm text-blue-900">{{ order.delivery_instructions }}</p>
        </div>

        <div class="mt-2" v-if="order.refund_status">
          <div class="text-sm font-semibold flex items-center gap-2">
            Request Status:
            <span :class="['px-2 py-1 rounded text-white', getStatusColor(`refund_${order.refund_status}`)]">
              {{ order.refund_status.replace('_',' ') }}
            </span>
            <!-- NEW: Chat button for refunds -->
            <button
              class="px-2 py-1 rounded border text-xs bg-blue-500 text-white hover:bg-blue-600 flex items-center gap-1"
              @click="openChat(order)"
            >
              <i class="pi pi-comments text-[10px]"></i> Chat
            </button>
          </div>
          <div class="text-xs text-gray-600 mt-1" v-if="order.refund_reason">
            Reason: {{ order.refund_reason }}
          </div>
          <div class="flex flex-wrap gap-2 mt-2" v-if="order.refund_evidence && order.refund_evidence.length">
            <img
              v-for="(img,i) in order.refund_evidence"
              :key="i"
              :src="evidenceUrl(img)"
              alt="evidence"
              class="w-20 h-20 object-cover border rounded"
            />
          </div>
        </div>
        
        <!-- NEW: Display existing rating -->
        <div v-if="order.rating" class="mt-2 bg-yellow-50 p-2 rounded border border-yellow-100">
            <div class="flex items-center gap-1">
                <span class="text-sm font-semibold text-yellow-800">Your Rating:</span>
                <div class="flex">
                    <i v-for="n in 5" :key="n" :class="['pi text-sm', n <= order.rating ? 'pi-star-fill text-yellow-500' : 'pi-star text-gray-300']"></i>
                </div>
            </div>
            <p v-if="order.feedback_comment" class="text-xs text-gray-600 mt-1 italic">"{{ order.feedback_comment }}"</p>
            <!-- NEW: Display feedback images -->
            <div class="flex flex-wrap gap-2 mt-2" v-if="order.feedback_images && order.feedback_images.length">
                <img
                  v-for="(img,i) in order.feedback_images"
                  :key="i"
                  :src="evidenceUrl(img)"
                  alt="feedback"
                  class="w-16 h-16 object-cover border rounded cursor-pointer hover:opacity-75"
                  @click="window.open(evidenceUrl(img), '_blank')"
                />
            </div>
        </div>

        <details class="mt-3">
          <summary class="cursor-pointer font-semibold text-sm text-gray-700 hover:text-gray-900 flex items-center gap-2 py-2">
            <i class="pi pi-box text-base"></i>
            Order Items ({{ order.items?.length || 0 }})
          </summary>
          <div class="mt-3 space-y-3 bg-gray-50 p-4 rounded-lg border border-gray-200">
            <div 
              v-for="item in order.items" 
              :key="item.id" 
              class="flex gap-3 bg-white p-3 rounded-lg shadow-sm border border-gray-100 hover:shadow-md transition-shadow"
            >
             
              <!-- Item Details -->
              <div class="flex-1 flex flex-col justify-between">
                <div>
                  <h4 class="font-semibold text-gray-800 text-sm">{{ item.name }}</h4>
                  <p v-if="item.variant" class="text-xs text-gray-500 mt-0.5">
                    <span class="font-medium">Variant:</span> {{ item.variant }}
                  </p>
                </div>
                
                <div class="flex items-center justify-between mt-2">
                  <div class="flex items-center gap-2 text-xs text-gray-600">
                    <span class="px-2 py-1 bg-gray-100 rounded font-medium">
                      Qty: {{ item.quantity }}
                    </span>
                    <span class="text-gray-400">×</span>
                    <span class="font-medium">₱{{ getSellingPriceForItem(item).toFixed(2) }}</span>
                  </div>
                  
                  <div class="text-right">
                    <p class="text-xs text-gray-500">Subtotal</p>
                    <p class="font-bold text-blue-600">₱{{ (getSellingPriceForItem(item) * item.quantity).toFixed(2) }}</p>
                  </div>
                </div>
              </div>
            </div>
            
            <!-- Summary Footer -->
            <div class="border-t border-gray-300 pt-3 mt-3">
              <div class="flex justify-between items-center">
                <span class="text-sm font-semibold text-gray-700">Items Subtotal</span>
                <span class="text-lg font-bold text-gray-900">₱{{ orderSubtotal(order).toFixed(2) }}</span>
              </div>
            </div>
          </div>
        </details>
      </div>
    </div>
    
    <!-- NEW: Feedback Dialog -->
    <div v-if="showFeedbackDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-xl font-bold mb-4">Rate Order #{{ feedbackOrder?.id }}</h3>
        
        <div class="flex flex-col items-center mb-4">
            <p class="text-sm text-gray-600 mb-2">How was your experience?</p>
            <!-- CHANGED: Use PrimeVue Rating component for reliable selection -->
            <Rating v-model="feedbackRating" :cancel="false" />
            <p class="text-xs text-gray-500 mt-1">{{ feedbackRating > 0 ? `${feedbackRating} Star${feedbackRating > 1 ? 's' : ''}` : 'Select a rating' }}</p>
        </div>

        <label class="block text-sm font-medium mb-1">Comments (Optional)</label>
        <textarea 
            v-model="feedbackComment" 
            rows="3" 
            class="w-full border rounded p-2 mb-4" 
            placeholder="Tell us what you liked or what we can improve..."
        ></textarea>

        <!-- NEW: Feedback Images Input -->
        <label class="block text-sm font-medium mb-1">Images (Optional)</label>
        <input
          type="file"
          accept="image/*"
          multiple
          @change="appendFeedbackFiles"
          class="mb-2 w-full text-sm"
        />
        
        <!-- Preview Feedback Files -->
        <div v-if="feedbackFiles.length" class="flex flex-wrap gap-2 mb-4">
          <div
            v-for="(f,i) in feedbackFiles"
            :key="f.name + '-' + i"
            class="border rounded p-2 text-xs flex flex-col items-center w-20 relative bg-gray-50"
          >
            <div class="truncate w-full text-center" :title="f.name">{{ f.name }}</div>
            <button
              type="button"
              @click="removeFeedbackFile(i)"
              class="absolute -top-2 -right-2 bg-red-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-[10px]"
            >x</button>
          </div>
        </div>

        <div class="flex gap-2">
          <button 
            @click="submitFeedback" 
            :disabled="submittingFeedback" 
            class="flex-1 bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 disabled:bg-gray-400"
          >
            {{ submittingFeedback ? 'Submitting...' : 'Submit Feedback' }}
          </button>
          <button 
            @click="showFeedbackDialog = false" 
            class="flex-1 bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700"
          >
            Cancel
          </button>
        </div>
      </div>
    </div>

    <!-- Proof Upload Dialog -->
    <div v-if="showProofDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-xl font-bold mb-4">Upload Proof of Payment</h3>
        <p class="text-sm text-gray-600 mb-4">Order #{{ selectedOrder?.id }}</p>

        <label class="block text-sm font-medium mb-2">Reference / Transaction No.</label>
        <!-- CHANGED: restrict to digits only with input handler + inputmode for mobile -->
        <input
          type="text"
          v-model="proofReference"
          @input="onProofReferenceInput"
          inputmode="numeric"
          pattern="[0-9]*"
          maxlength="30"
          placeholder="Enter payment reference number (digits only)"
          class="mb-4 w-full border rounded p-2"
        />
        <div class="text-xs text-gray-500 mb-2">Digits only. Non-digit characters will be removed.</div>

        <input
          type="file"
          multiple
          @change="handleFileUpload"
          accept="image/*"
          class="mb-2 w-full"
        />
        <div class="text-xs text-gray-500 mb-4">{{ proofFiles.length }} file(s) selected</div>

        <div class="flex gap-2">
          <button
            @click="uploadProof"
            :disabled="uploading || !isProofReferenceValid()"
            class="flex-1 bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 disabled:bg-gray-400"
          >
            {{ uploading ? 'Uploading...' : 'Upload & Proceed' }}
          </button>
          <button @click="showProofDialog = false" class="flex-1 bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700">
            Cancel
          </button>
        </div>
      </div>
    </div>
    
    <!-- Invoice Dialog -->
    <div v-if="showInvoiceDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-2xl w-full relative">
        <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closeInvoice">✖</button>
        <div class="mb-4">
          <h3 class="text-2xl font-bold">Invoice</h3>
          <p class="text-sm text-gray-600">Order #{{ invoiceOrder?.id }} • {{ invoiceOrder?.created_at ? new Date(invoiceOrder.created_at).toLocaleString() : '' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-4 text-sm mb-4">
          <div>
            <p class="text-gray-600">Customer</p>
            <p class="font-semibold">{{ (invoiceOrder?.consumer?.name) || (invoiceOrder?.user?.name) || '-' }}</p>
            <p class="text-gray-600 mt-2">Delivery Address</p>
            <p class="font-semibold">{{ invoiceOrder?.delivery_address || invoiceOrder?.shipping_address || '-' }}</p>
          </div>
          <div>
            <p class="text-gray-600">Status</p>
            <p class="font-semibold capitalize">{{ getStatusDisplayText(invoiceOrder?.status || '') }}</p>
            <p class="text-gray-600 mt-2">Payment Method</p>
            <p class="font-semibold uppercase">{{ invoiceOrder?.payment_method }}</p>
          </div>
        </div>

        <!-- NEW: Notes in Invoice -->
        <div class="grid grid-cols-2 gap-4 text-sm mb-4" v-if="invoiceOrder?.note_to_seller || invoiceOrder?.delivery_instructions">
            <div v-if="invoiceOrder.note_to_seller">
                <p class="text-gray-600">Note to Seller</p>
                <p class="font-semibold bg-gray-50 p-2 rounded border">{{ invoiceOrder.note_to_seller }}</p>
            </div>
            <div v-if="invoiceOrder.delivery_instructions">
                <p class="text-gray-600">Delivery Instructions</p>
                <p class="font-semibold bg-gray-50 p-2 rounded border">{{ invoiceOrder.delivery_instructions }}</p>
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
            <div class="col-span-2 text-right">₱{{ getSellingPriceForItem(it).toFixed(2) }}</div>
            <div class="col-span-2 text-right">₱{{ (getSellingPriceForItem(it) * Number(it.quantity || 0)).toFixed(2) }}</div>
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
            <div v-if="(invoiceOrder?.quality_fee_applies || (invoiceOrder?.status === 'delivery_failed')) && invoiceOrder?.quality_fee"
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
          <button class="bg-blue-600 text-white px-4 py-2 rounded" @click="printInvoice">Print</button>
        </div>
      </div>
    </div>
    
    <!-- Refund Dialog -->
    <div v-if="showRefundDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
      <div class="bg-white rounded-lg p-6 max-w-md w-full">
        <h3 class="text-xl font-bold mb-2">Revert Order Request</h3>
        <p class="text-sm text-gray-600 mb-4">Order #{{ refundOrder?.id }}</p>
        <label class="block text-sm font-medium mb-1">Reason</label>
        <textarea v-model="refundReason" rows="4" class="w-full border rounded p-2 mb-4" placeholder="Describe the issue"></textarea>
        <label class="block text-sm font-medium mb-1">Evidence (images)</label>
        <!-- CHANGED: remove multiple, append on each selection -->
        <input
          type="file"
          accept="image/*"
          @change="appendRefundFiles"
          class="mb-3 w-full"
        />
        <div class="text-xs text-gray-500 mb-4">{{ refundFiles.length }} file(s) selected</div>

        <!-- NEW: preview list -->
        <div v-if="refundFiles.length" class="flex flex-wrap gap-2 mb-4">
          <div
            v-for="(f,i) in refundFiles"
            :key="f.name + '-' + f.lastModified + '-' + i"
            class="border rounded p-2 text-xs flex flex-col items-center w-24"
          >
            <div class="truncate w-full" :title="f.name">{{ f.name }}</div>
            <div class="text-[10px] text-gray-500">{{ (f.size/1024).toFixed(1) }} KB</div>
            <button
              type="button"
              @click="removeRefundFile(i)"
              class="mt-1 bg-red-500 text-white rounded px-1 py-0.5 text-[10px]"
            >x</button>
          </div>
        </div>

        <div class="flex gap-2">
          <button
            @click="submitRefund"
            :disabled="requestingRefund"
            class="flex-1 bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 disabled:bg-gray-400"
          >{{ requestingRefund ? 'Submitting...' : 'Submit Request' }}</button>
          <button
            @click="showRefundDialog = false"
            class="flex-1 bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700"
          >Cancel</button>
        </div>
      </div>
    </div>

    <!-- NEW: Proof Viewer Dialog -->
    <Dialog
      v-model:visible="showProofViewerDialog"
      modal
      header="Payment Proof"
      :closable="true"
      :dismissableMask="true"
    >
      <div class="p-2">
        <img v-if="proofUrl" :src="proofUrl" alt="Payment Proof" class="max-h-[70vh] w-auto mx-auto object-contain border rounded" />
        <div class="mt-3 flex justify-end">
          <button class="bg-gray-200 px-3 py-1 rounded" @click="closeProof">Close</button>
        </div>
      </div>
    </Dialog>

    <!-- REPLACED: global loading dialog spinner -> GIF -->
    <Dialog :visible="globalLoading()" modal :closable="false" header="Processing">
      <div class="flex justify-center p-6">
        <img src="/images/loadingMush.gif" alt="Loading..." style="width:200px;height:200px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
/* Add any component-specific styles here */
</style>

<!-- NOTE: AdminRefunds.vue polls /api/admin/refunds; nothing to change here. -->
