<script setup>
import { ref, onMounted, computed, onUnmounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';
import axios from 'axios';

const products = ref([]); // now real orders
const toast = useToast();

// map of item_id -> selling_price
const itemPriceMap = ref({});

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
        console.error('Failed to load item-masters', e);
    }
};

const riders = ref([]);
const riderSelection = ref({});
const assigning = ref({});

// NEW: missing refs
const isPolling = ref(false);
const pollTimer = ref(null);

// NEW: proof viewer state for admin
const showProofViewerDialog = ref(false);
const proofUrl = ref(null);
const proofOrder = ref(null); // NEW

const replaceProducts = (rows) => {
    products.value.splice(0, products.value.length, ...rows);
};

const syncSelections = (rows) => {
    const next = { ...riderSelection.value };
    const visibleIds = new Set(rows.map(r => r.id));
    rows.forEach(o => {
        if (o.rider_id) next[o.id] = o.rider_id;
        else if (!(o.id in next)) next[o.id] = null;
    });
    Object.keys(next).forEach(id => {
        if (!visibleIds.has(Number(id))) delete next[id];
    });
    riderSelection.value = next;
};

const loadRiders = async () => {
    try {
        const token = localStorage.getItem('token');
        if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        else delete axios.defaults.headers.common['Authorization'];

        const res = await axios.get('http://127.0.0.1:8000/api/admin/riders');
        riders.value = res.data || [];
    } catch (e) {
        console.error('Failed to load riders', e);
        toast.add({ severity: 'error', summary: 'Error', detail: 'Unable to load riders', life: 3000 });
    }
};

const loadOrders = async (force = false) => {
    try {
        if (isPolling.value && !force) return; // prevent overlap unless forced
        isPolling.value = true;

        const token = localStorage.getItem('token');
        if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        else delete axios.defaults.headers.common['Authorization'];

        const res = await axios.get('http://127.0.0.1:8000/api/admin/orders');
        const rows = (res.data || []).map(o => {
            // decode items if string
            if (typeof o.items === 'string') {
                try { o.items = JSON.parse(o.items) || []; } catch { o.items = []; }
            }
            // compute total kg if not present
            if (!Number.isFinite(Number(o.total_kg))) {
                const kg = (Array.isArray(o.items) ? o.items : []).reduce((s, it) => s + Number(it.quantity || 0), 0);
                o.total_kg = Number(kg.toFixed(2));
            }
            // normalize delivery charge with fallback to user's delivery_fee
            const dc = parseFloat(o.delivery_charge);
            const uf = parseFloat(o.user_delivery_fee);
            o._delivery_charge = (Number.isFinite(dc) && dc > 0) ? dc : (Number.isFinite(uf) ? uf : 0);
            return o;
        });
        replaceProducts(rows);
        syncSelections(rows);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load orders', life: 3000 });
    } finally {
        isPolling.value = false;
    }
};

onMounted(() => {
    loadOrders(true); // initial force
    loadItemMasters();
    loadRiders();
    // Silent auto-refresh every 5s
    pollTimer.value = setInterval(() => {
        loadOrders().catch(() => {});
    }, 5000);
});

onUnmounted(() => {
    if (pollTimer.value) {
        clearInterval(pollTimer.value);
        pollTimer.value = null;
    }
});

// prefer selling price over any farmer or stored item price
const getSellingPriceForItem = (it) => {
    const id = Number(it?.item_id ?? it?.id);
    const sp = itemPriceMap.value[id];
    const fallback = parseFloat(it?.price || 0);
    return (Number.isFinite(sp) && sp > 0) ? sp : fallback;
};

function toggleStatus(order) {
    const cur = String(order?.status || '').toLowerCase();
    let next = null;
    if (cur === 'accepted') next = 'packed';
    else if (cur === 'packed') next = 'out_for_delivery';
    // BLOCK: admin cannot mark delivered
    else if (cur === 'out_for_delivery') {
        toast.add({ severity: 'warn', summary: 'Not allowed', detail: 'Only riders can complete delivery', life: 2500 });
        return;
    }

    if (!next) {
        toast.add({ severity: 'warn', summary: 'Not allowed', detail: `Cannot advance from "${cur.replaceAll('_',' ')}"`, life: 2500 });
        return;
    }

    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`; else delete axios.defaults.headers.common['Authorization'];

    axios.post(`http://127.0.0.1:8000/api/admin/orders/${order.id}/status`, { status: next })
        .then(() => {
            toast.add({ severity: 'success', summary: 'Status Updated', detail: `Order #${order.id} → ${next.replaceAll('_',' ')}`, life: 2000 });
            loadOrders();
        })
        .catch(err => {
            const msg = err.response?.data?.message || 'Failed to update';
            toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 3000 });
        });
}

const showInvoiceDialog = ref(false);
const invoiceOrder = ref(null);

// NEW: remove fee / delivery charge state + helpers (uses existing routes/api.php closures)
const removing = ref({});

// NEW: normalize possible ref/proxy passed from template
const unwrapOrder = (maybe) => {
    return (maybe && typeof maybe === 'object' && 'value' in maybe) ? maybe.value : maybe;
};

// NEW: consistent auth header setter
const setAuthHeader = () => {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];
};

// NEW: better axios error message
const axiosErrorMessage = (e) => {
    const msg =
        e?.response?.data?.message ||
        (typeof e?.response?.data === 'string' ? e.response.data : null) ||
        e?.message ||
        'Request failed';
    const code = e?.response?.status ? ` (HTTP ${e.response.status})` : '';
    return `${msg}${code}`;
};

const removeQualityFee = async (orderLike) => {
    const order = unwrapOrder(orderLike);
    const orderId = order?.id;
    if (!orderId) {
        toast.add({ severity: 'warn', summary: 'Missing order', detail: 'Order ID not found', life: 2500 });
        return;
    }
    if (removing.value[orderId]) return;
    removing.value[orderId] = true;

    try {
        setAuthHeader();
        const res = await axios.post(`/api/admin/orders/${orderId}/remove-quality-fee`);
        toast.add({ severity: 'success', summary: 'Updated', detail: res?.data?.message || 'Quality fee removed', life: 2500 });

        // keep invoice dialog in-sync immediately
        if (invoiceOrder.value?.id === orderId) {
            invoiceOrder.value.quality_fee = 0;
            invoiceOrder.value.quality_fee_applies = false;
        }

        await loadOrders(true); // force refresh so UI matches DB
    } catch (e) {
        console.error('removeQualityFee failed:', e);
        toast.add({ severity: 'error', summary: 'Error', detail: axiosErrorMessage(e), life: 3500 });
    } finally {
        removing.value[orderId] = false;
    }
};

const removeDeliveryCharge = async (orderLike) => {
    const order = unwrapOrder(orderLike);
    const orderId = order?.id;
    if (!orderId) {
        toast.add({ severity: 'warn', summary: 'Missing order', detail: 'Order ID not found', life: 2500 });
        return;
    }
    if (removing.value[orderId]) return;
    removing.value[orderId] = true;

    try {
        setAuthHeader();
        const res = await axios.post(`/api/admin/orders/${orderId}/remove-delivery-charge`);
        toast.add({ severity: 'success', summary: 'Updated', detail: res?.data?.message || 'Delivery charge removed', life: 2500 });

        // keep invoice dialog in-sync immediately
        if (invoiceOrder.value?.id === orderId) {
            invoiceOrder.value.delivery_charge = 0;
            invoiceOrder.value._delivery_charge = 0;
        }

        await loadOrders(true);
    } catch (e) {
        console.error('removeDeliveryCharge failed:', e);
        toast.add({ severity: 'error', summary: 'Error', detail: axiosErrorMessage(e), life: 3500 });
    } finally {
        removing.value[orderId] = false;
    }
};

const openInvoice = async (order) => {
    invoiceOrder.value = order;
    showInvoiceDialog.value = true;

    // Workaround: Fetch consumer contact if missing
    if (!order.consumer_contact_no && !order.consumer?.contact_no) {
        const uid = order.user_id || order.consumer_id || order.consumer?.id;
        if (uid) {
            try {
                const token = localStorage.getItem('token');
                if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
                
                // Fetch user details using the user ID
                const res = await axios.get(`http://127.0.0.1:8000/api/users/${uid}`);
                const user = res.data.message || res.data;
                
                if (user?.contact_no) {
                    // Update the order object with the fetched contact number
                    if (invoiceOrder.value.consumer) {
                        invoiceOrder.value.consumer.contact_no = user.contact_no;
                    } else {
                        invoiceOrder.value.consumer_contact_no = user.contact_no;
                    }
                }
            } catch (e) {
                console.error('Failed to fetch consumer contact', e);
            }
        }
    }
};
const closeInvoice = () => {
    showInvoiceDialog.value = false;
    invoiceOrder.value = null;
};
const orderSubtotal = (order) => {
    const items = order?.items || [];
    return items.reduce((sum, it) => sum + (getSellingPriceForItem(it) * Number(it.quantity || 0)), 0);
};
const getDeliveryCharge = (order) => {
    if (Number.isFinite(order?._delivery_charge)) return Number(order._delivery_charge);
    const v =
        order?.delivery_charge ??
        order?.user_delivery_fee ??
        order?.consumer?.delivery_fee ??
        0;
    return parseFloat(v) || 0;
};
// NEW: total kg and overweight fee
const totalKgFromItems = (order) => {
    const items = order?.items || [];
    return items.reduce((kg, it) => kg + Number(it.quantity || 0), 0);
};
const getOverweightFee = (order) => {
    const kg = totalKgFromItems(order);
    const over = Math.max(0, kg - 10);
    return over * 10;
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
const getVehicleInfoForOrder = (order) => {
  const kg = totalKgFromItems(order);
  const type = getVehicleForWeight(kg);
  return { ...vehicleCapacities[type], type };
};

const grandTotal = (order) => {
    const delivery = getDeliveryCharge(order);
    const qualityFee = parseFloat(order?.quality_fee || 0);
    const subtotal = orderSubtotal(order);
    const applies = !!order?.quality_fee_applies || ((order?.status||'').toLowerCase()==='delivery_failed');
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
const printInvoice = () => window.print();


// NEW: tab + filtered dataset
const activeTab = ref('active');
const displayedOrders = computed(() => {
    const rows = products.value || [];
    if (activeTab.value === 'history') {
        return rows.filter(o => String(o.status || '').toLowerCase() === 'delivered');
    }
    return rows.filter(o => String(o.status || '').toLowerCase() !== 'delivered');
});

// NEW: rating stars helper
const stars = (n) => Array.from({ length: 5 }, (_, i) => i < Math.floor(Number(n || 0)));

// CHANGED: rider assignment logic
const needsAssignment = (order) => {
    const status = String(order?.status || '').toLowerCase();
    if (status === 'delivery_failed') return true; // re-assign unlimited times
    return ['pending', 'paid'].includes(status) && !order?.rider_id;
};
// NEW: normalize vehicle type
const normalizeVehicleType = (rider) => {
    const s = String(rider?.vehicle_type || '').trim().toLowerCase();
    if (['motor', 'motorcycle', 'mc', 'bike'].includes(s)) return 'motorcycle';
    if (['sedan', 'car'].includes(s)) return 'sedan';
    if (['van', 'mpv'].includes(s)) return 'van';
    return s || 'unknown';
};
// NEW: robust capacity getter (prefer available, fallback to vehicle)
const getRiderCapacityKg = (rider) => {
    const avail = parseFloat(rider?.available_capacity_kilo);
    const cap = parseFloat(rider?.vehicle_capacity_kilo);
    const a = Number.isFinite(avail) && avail > 0 ? avail : 0;
    const c = Number.isFinite(cap) && cap > 0 ? cap : 0;
    return Math.max(a, c);
};
// CHANGED: canCarry uses normalized capacity
const canCarry = (rider, orderKg) => {
    const need = parseFloat(orderKg ?? 0);
    const capacity = getRiderCapacityKg(rider);
    return Number.isFinite(need) && Number.isFinite(capacity) && capacity >= need;
};
// CHANGED: isVehicleAllowed uses normalized type
const isVehicleAllowed = (order, rider) => {
    const need = parseFloat(order?.total_kg ?? 0);
    const type = normalizeVehicleType(rider);
    // Disallow sedan for very small loads; motorcycles are allowed
    if (Number.isFinite(need) && need > 0 && need < 10 && type === 'sedan') return false;
    return true;
};
const assignRider = async (order) => {
    const riderId = riderSelection.value[order.id];
    const parsed = riderId != null ? Number(riderId) : null;
    if (!parsed) {
        toast.add({ severity: 'warn', summary: 'Select rider', detail: 'Pick a rider before assigning', life: 2500 });
        return;
    }
    assigning.value[order.id] = true;
    try {
        const token = localStorage.getItem('token');
        if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        else delete axios.defaults.headers.common['Authorization'];

        await axios.post(`http://127.0.0.1:8000/api/admin/orders/${order.id}/assign`, { rider_id: parsed });
        toast.add({ severity: 'success', summary: 'Assigned', detail: `Order #${order.id} assigned`, life: 2500 });
        await Promise.all([loadOrders(), loadRiders()]); // ensures available_capacity_kilo updates
    } catch (e) {
        const msg = e.response?.data?.message || 'Failed to assign rider';
        toast.add({ severity: 'error', summary: 'Error', detail: msg, life: 3000 });
    } finally {
        assigning.value[order.id] = false;
    }
};

// NEW: Status descriptions
const getStatusDescription = (status) => {
    const s = (status || '').toLowerCase();
    const map = {
        pending: 'Order placed, waiting for admin processing.',
        awaiting_payment: 'Waiting for customer to upload proof of payment.',
        awaiting_verification: 'Payment proof uploaded, waiting for admin verification.',
        paid: 'Payment verified. Order is being prepared.',
        assigned: 'Rider assigned. Waiting for rider acceptance.',
        accepted: 'Rider accepted. Order is being prepared for pickup.',
        packed: 'Order packed and ready for rider pickup.',
        out_for_delivery: 'Rider has picked up the order and is on the way.',
        dropped_off: 'Rider has arrived at delivery location.',
        delivered: 'Order successfully delivered.',
        delivery_failed: 'Delivery attempt failed (e.g. customer unreachable).',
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

// Add a small pill color helper (compact)
const statusPillClass = (status) => {
    const s = String(status || '').toLowerCase();
    const map = {
        pending: 'bg-yellow-500',
        awaiting_payment: 'bg-orange-500',
        awaiting_verification: 'bg-indigo-500',
        paid: 'bg-green-600',
        assigned: 'bg-blue-500',
        accepted: 'bg-blue-600',
        packed: 'bg-teal-600',
        out_for_delivery: 'bg-cyan-600',
        dropped_off: 'bg-cyan-600',
        delivery_failed: 'bg-red-500',
        cancelled: 'bg-red-700',
        delivered: 'bg-gray-500',
    };
    return map[s] || 'bg-gray-400';
};

// Helper to open FloatingChat with a specific audience (rider | consumer)
const openChatWith = (order, audience) => {
    if (!order?.id) return;
    window.dispatchEvent(new CustomEvent('open-chat', { detail: { orderId: order.id, channel: audience } }));
};

// Add a tiny helper to create tel: links safely
const telHref = (num) => {
    if (!num) return '';
    const cleaned = String(num).replace(/[^\d+]/g, '');
    return `tel:${cleaned}`;
};
</script>

<template>
    <div class="p-6 bg-surface-50 dark:bg-surface-950 min-h-screen">
        <div class="card p-6 bg-white dark:bg-surface-900 rounded shadow-md">
            <div class="font-semibold text-4xl mb-2 text-surface-900 dark:text-surface-0">Order Status</div>

            <!-- NEW: Tabs -->
            <div class="flex gap-2 mb-4">
                <button
                    @click="activeTab = 'active'"
                    :class="['px-3 py-2 rounded', activeTab === 'active' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']"
                >
                    Active Orders
                </button>
                <button
                    @click="activeTab = 'history'"
                    :class="['px-3 py-2 rounded', activeTab === 'history' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700']"
                >
                    Order History
                </button>
            </div>

            <!-- NEW: Low Stock Alert for orders -->
            <div v-if="activeTab === 'active' && (displayedOrders || []).some(o => Number(o.total_kg) < 5)" class="mb-4">
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded">
                    <span class="font-bold">Low Stock Alert:</span>
                    <span v-for="o in displayedOrders.filter(o => Number(o.total_kg) < 5)" :key="o.id">
                        Order #{{ o.id }}: {{ Number(o.total_kg).toFixed(2) }} kg (below minimum 5kg)
                    </span>
                </div>
            </div>

            <!-- REPLACED: DataTable -> compact cards -->
            <!-- Empty -->
            <div v-if="(displayedOrders || []).length === 0" class="text-center py-8 text-gray-500">
                No orders in this tab
            </div>

            <!-- Cards -->
            <div v-else class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div v-for="o in displayedOrders" :key="o.id" class="border rounded-lg p-3 shadow-sm flex flex-col">
                    <!-- Header -->
                    <div class="flex justify-between items-start mb-2">
                        <div>
                            <h3 class="font-bold text-lg">
                                Order #{{ o.id }}
                                <!-- NEW: Show reverted order label -->
                                <span v-if="o.refund_status === 'reverted'" class="ml-2 text-xs font-semibold text-white bg-purple-600 px-2 py-1 rounded-full">
                                    Reverted Order
                                </span>
                            </h3>
                            <p class="text-xs text-gray-500">{{ o.created_at ? new Date(o.created_at).toLocaleString() : '' }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span :class="['px-2 py-1 rounded-full text-white text-xs', statusPillClass(o.status)]">
                                {{ (o.status || '').replace('_',' ') }}
                            </span>
                            <i
                                class="pi pi-info-circle text-gray-400 cursor-pointer"
                                v-tooltip.top="getStatusDescription(o.status)"
                                @click="showStatusInfo(o.status)"
                            ></i>
                        </div>
                    </div>

                    <!-- Body -->
                    <div class="text-sm space-y-1 mb-3">
                        <p><span class="text-gray-600">Customer:</span> {{ o.consumer_name || '—' }}</p>
                        <p><span class="text-gray-600">Contact:</span>
                            <a v-if="o.consumer_contact_no" :href="telHref(o.consumer_contact_no)" class="text-blue-600 hover:underline">{{ o.consumer_contact_no }}</a>
                            <span v-else>—</span>
                        </p>
                        <p><span class="text-gray-600">Total:</span> <span class="font-bold">₱{{ grandTotal(o).toFixed(2) }}</span> ({{ Number(o.total_kg || 0).toFixed(2) }} kg)</p>
                        <div v-if="o.rider_id" class="text-xs bg-blue-50 p-1.5 rounded">
                            <span class="font-semibold text-blue-800">Rider:</span> {{ o.rider_name }}
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="space-y-2 mb-3 text-xs">
                        <div v-if="o.note_to_seller" class="bg-gray-50 p-1.5 rounded border">
                            <p class="font-semibold text-gray-700">Note to Seller:</p>
                            <p class="text-gray-800 break-words">{{ o.note_to_seller }}</p>
                        </div>
                        <div v-if="o.delivery_instructions" class="bg-blue-50 p-1.5 rounded border border-blue-100">
                            <p class="font-semibold text-blue-800">Delivery Instructions:</p>
                            <p class="text-blue-900 break-words">{{ o.delivery_instructions }}</p>
                        </div>
                    </div>

                    <!-- NEW: Feedback Detail View (visible in Feedback tab or History) -->
                    <div v-if="o.rating || o.feedback_comment" class="mt-2 border-t pt-2 bg-yellow-50 p-2 rounded">
                        <p class="text-[10px] font-bold text-yellow-800 uppercase mb-1">Customer Feedback</p>
                        <div class="flex items-center gap-1 mb-1">
                            <i v-for="(filled, i) in stars(o.rating)" :key="i" :class="['pi text-[10px]', filled ? 'pi-star-fill text-yellow-500' : 'pi-star text-gray-300']"></i>
                            <span class="text-[10px] text-gray-600 ml-1">{{ Number(o.rating || 0) }}/5</span>
                        </div>
                        <p v-if="o.feedback_comment" class="text-xs italic text-gray-700">"{{ o.feedback_comment }}"</p>
                        
                        <!-- NEW: View Feedback Images label/button + thumbnails -->
                        <div v-if="o.feedback_images && o.feedback_images.length" class="mt-2">
                           <div class="flex items-center justify-between mb-1">
                               <span class="text-[10px] text-gray-500 font-semibold">Images:</span>
                               <Button 
                                 label="View Images" 
                                 icon="pi pi-external-link" 
                                 size="small" 
                                 text 
                                 class="p-0 text-[10px]" 
                                 @click="proofUrl = o.feedback_images[0]; showProofViewerDialog = true" 
                               />
                           </div>
                           <div class="flex gap-1">
                               <img 
                                v-for="(img, idx) in o.feedback_images" 
                                :key="idx" :src="img" 
                                class="w-10 h-10 object-cover rounded border cursor-pointer hover:ring-2 hover:ring-blue-400 transition-all" 
                                @click="proofUrl = img; showProofViewerDialog = true" 
                               />
                           </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="mt-auto space-y-2">
                        <div v-if="needsAssignment(o)" class="grid grid-cols-[1fr_auto] gap-2">
                            <select v-model="riderSelection[o.id]" class="p-2 border rounded text-xs w-full">
                                <option :value="null" disabled>Select rider</option>
                                <!-- CHANGED: filter uses normalized helpers -->
                                <option
                                    v-for="r in riders.filter(r => canCarry(r, o.total_kg) && isVehicleAllowed(o, r))"
                                    :key="r.rider_id"
                                    :value="r.rider_id"
                                >
                                    {{ r.name || ('Rider #' + r.rider_id) }}
                                    ({{ Number(getRiderCapacityKg(r) || 0).toFixed(2) }}kg: {{ normalizeVehicleType(r) || '—' }})
                                    • avail: {{ Number(r.available_capacity_kilo || 0).toFixed(2) }}kg
                                </option>
                            </select>
                            <Button
                                size="small"
                                :label="assigning[o.id] ? '...' : 'Assign'"
                                :disabled="assigning[o.id]"
                                @click="assignRider(o)"
                            />
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button v-if="['accepted','packed'].includes((o.status||'').toLowerCase())"
                                :label="(o.status||'').toLowerCase()==='accepted' ? 'Mark Packed' : 'Mark Out for Delivery'"
                                :severity="(o.status||'').toLowerCase()==='accepted' ? 'success' : 'warning'"
                                size="small"
                                @click="toggleStatus(o)"
                                class="flex-1"
                            />
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button label="Invoice" size="small" severity="secondary" @click="openInvoice(o)" class="flex-1" />
                            <Button label="Chat Consumer" size="small" severity="success" @click="openChatWith(o, 'consumer')" class="flex-1" />
                            <!-- NEW: View Proofs Button -->
                            <Button
                                v-if="o.proof_of_delivery_path || o.proof_of_payment_path"
                                label="View Proofs"
                                size="small"
                                severity="info"
                                @click="proofOrder = o; showProofViewerDialog = true"
                                class="flex-1"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer actions (kept) -->
        <div class="flex justify-between items-center mt-6">
            <Button as="a" label="Back to Dashboard" href="adminorderreceived" />
        </div>

        <!-- Invoice Dialog (kept) -->
        <div v-if="showInvoiceDialog" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg p-6 max-w-2xl w-full relative">
                <button class="absolute top-3 right-3 text-gray-600 hover:text-black" @click="closeInvoice">✖</button>
                <div class="mb-4">
                    <h3 class="text-2xl font-bold">Invoice</h3>
                    <p class="text-sm text-gray-600">Order #{{ invoiceOrder?.id }}</p>
                </div>

                <div class="grid grid-cols-2 gap-4 text-sm mb-4">
                    <div>
                        <p class="text-gray-600">Consumer</p>
                        <p class="font-semibold">{{ invoiceOrder?.consumer_name || (invoiceOrder?.consumer?.name) || '-' }}</p>
                        <p class="text-gray-600 mt-2">Contact Number</p>
                        <!-- CHANGED: clickable consumer contact -->
                        <a
                            v-if="invoiceOrder?.consumer_contact_no || invoiceOrder?.consumer?.contact_no"
                            :href="telHref(invoiceOrder?.consumer_contact_no || invoiceOrder?.consumer?.contact_no)"
                            class="font-semibold text-blue-600 hover:underline"
                        >
                            {{ invoiceOrder?.consumer_contact_no || invoiceOrder?.consumer?.contact_no }}
                        </a>
                        <span v-else class="font-semibold">-</span>
                        <p class="text-gray-600 mt-2">Delivery Address</p>
                        <p class="font-semibold">{{ invoiceOrder?.delivery_address || invoiceOrder?.consumer_address || '-' }}</p>
                    </div>
                    <div>
                        <p class="text-gray-600">Status</p>
                        <p class="font-semibold capitalize">{{ (invoiceOrder?.status || '').replace('_',' ') }}</p>
                        <p class="text-gray-600 mt-2">Payment Method</p>
                        <p class="font-semibold uppercase">{{ invoiceOrder?.payment_method || '-' }}</p>
                    </div>
                </div>

                <!-- NEW: Notes -->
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
                                <span>{{ getVehicleInfoForOrder(invoiceOrder).label === 'Motorcycle' ? '🏍️' : 
                                         getVehicleInfoForOrder(invoiceOrder).label === 'Sedan' ? '🚗' : 
                                         getVehicleInfoForOrder(invoiceOrder).label === 'SUV' ? '🚙' : '🚐' }}</span>
                                {{ getVehicleInfoForOrder(invoiceOrder).label }} Delivery
                                <span class="text-xs text-gray-500">({{ totalKgFromItems(invoiceOrder).toFixed(2) }}kg)</span>
                            </span>
                            <span class="text-xs text-gray-500">{{ (getVehicleInfoForOrder(invoiceOrder).multiplier * 100).toFixed(0) }}% rate</span>
                        </div>

                        <!-- CHANGED: Delivery Charge with Remove button -->
                        <div class="flex justify-between text-sm mt-1">
                            <span class="flex items-center gap-2">
                                Delivery Charge
                                <button
                                    v-if="(invoiceOrder?.status || '').toLowerCase() === 'delivery_failed' && getDeliveryCharge(invoiceOrder) > 0"
                                    class="text-xs text-red-600 underline disabled:opacity-50 disabled:cursor-not-allowed"
                                    :disabled="removing[invoiceOrder?.id]"
                                    @click="removeDeliveryCharge(invoiceOrder)"
                                >Remove</button>
                            </span>
                            <span>₱{{ getDeliveryCharge(invoiceOrder).toFixed(2) }}</span>
                        </div>

                        <!-- CHANGED: show quality fee permanently when flag applies + Remove button -->
                        <div
                            v-if="(invoiceOrder?.quality_fee_applies || ((invoiceOrder?.status||'').toLowerCase()==='delivery_failed')) && invoiceOrder?.quality_fee"
                            class="flex justify-between text-sm mt-1 text-red-600"
                        >
                            <span class="flex items-center gap-2">
                                Quality Fee (15%)
                                <button
                                    v-if="(invoiceOrder?.status || '').toLowerCase() === 'delivery_failed' && parseFloat(invoiceOrder.quality_fee) > 0"
                                    class="text-xs text-red-600 underline disabled:opacity-50 disabled:cursor-not-allowed"
                                    :disabled="removing[invoiceOrder?.id]"
                                    @click="removeQualityFee(invoiceOrder)"
                                >Remove</button>
                            </span>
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
                    <Button label="Close" severity="secondary" @click="closeInvoice" />
                    <Button label="Print" severity="primary" @click="printInvoice" />
                </div>
            </div>
        </div>

        <!-- NEW: Proof Viewer Dialog -->
        <Dialog
            v-model:visible="showProofViewerDialog"
            modal
            :header="proofUrl ? 'View Image' : 'Order Proofs'"
            :closable="true"
            :dismissableMask="true"
            @after-hide="proofOrder = null; proofUrl = null"
        >
            <div v-if="proofUrl" class="p-2">
                <img :src="proofUrl" alt="Attachment" class="max-h-[70vh] w-auto mx-auto object-contain border rounded" />
                <div class="mt-3 flex justify-end">
                    <Button label="Close" severity="secondary" @click="showProofViewerDialog = false" />
                </div>
            </div>
            <div v-else-if="proofOrder" class="p-2 space-y-4">
                <!-- Proof of Delivery -->
                <div v-if="proofOrder.proof_of_delivery_path">
                    <h4 class="font-semibold mb-2">Proof of Delivery</h4>
                    <img :src="proofOrder.proof_of_delivery_path" alt="Proof of Delivery" class="max-h-[60vh] w-auto mx-auto object-contain border rounded" />
                </div>
                <div v-else>
                    <h4 class="font-semibold mb-2">Proof of Delivery</h4>
                    <p class="text-sm text-gray-500">No proof of delivery uploaded.</p>
                </div>

                <!-- Proof of Payment (COD) -->
                <div v-if="String(proofOrder.payment_method || '').toLowerCase() === 'cod'">
                    <div class="border-t pt-4 mt-4">
                        <div v-if="proofOrder.proof_of_payment_path">
                            <h4 class="font-semibold mb-2">Proof of Payment (COD)</h4>
                            <img :src="proofOrder.proof_of_payment_path" alt="Proof of Payment" class="max-h-[60vh] w-auto mx-auto object-contain border rounded" />
                        </div>
                        <div v-else>
                            <h4 class="font-semibold mb-2">Proof of Payment (COD)</h4>
                            <p class="text-sm text-gray-500">No proof of payment uploaded for this COD order.</p>
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex justify-end">
                    <button class="bg-gray-200 px-3 py-1 rounded" @click="showProofViewerDialog = false">Close</button>
                </div>
            </div>
        </Dialog>
    </div>
</template>
