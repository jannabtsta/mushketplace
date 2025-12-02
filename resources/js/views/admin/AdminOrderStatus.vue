<script setup>
import { ref, onMounted, computed, onUnmounted } from 'vue';
import { ProductService } from '@/service/ProductService';
import { useToast } from 'primevue/usetoast';
import axios from 'axios';

import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';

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
                o.total_kg = Number(kg.toFixed(3));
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
    // CHANGED: prefer normalized value computed on load
    if (Number.isFinite(order?._delivery_charge)) return Number(order._delivery_charge);
    const v =
        order?.delivery_charge ??
        order?.user_delivery_fee ??
        order?.consumer?.delivery_fee ??
        0;
    return parseFloat(v) || 0;
};
const grandTotal = (order) => {
    const delivery = getDeliveryCharge(order);
    const qualityFee = parseFloat(order?.quality_fee || 0);
    const subtotal = orderSubtotal(order);
    const applies = !!order?.quality_fee_applies || ((order?.status||'').toLowerCase()==='delivery_failed');

    if (applies) {
        const pm = String(order?.payment_method || '').toLowerCase();
        return pm === 'cod'
            ? subtotal + delivery + qualityFee
            : delivery + qualityFee;
    }

    return subtotal + delivery;
};
const printInvoice = () => window.print();


// NEW: tab + filtered dataset
const activeTab = ref('active');
const displayedOrders = computed(() => {
    const rows = products.value || [];
    return activeTab.value === 'history'
        ? rows.filter(o => String(o.status || '').toLowerCase() === 'delivered')
        : rows.filter(o => String(o.status || '').toLowerCase() !== 'delivered');
});

// CHANGED: rider assignment logic
const needsAssignment = (order) => {
    const status = String(order?.status || '').toLowerCase();
    if (status === 'delivery_failed') return true; // re-assign unlimited times
    return ['pending', 'paid'].includes(status) && !order?.rider_id;
};
const canCarry = (rider, orderKg) => {
    const need = parseFloat(orderKg ?? 0);
    const avail = parseFloat(rider?.available_capacity_kilo ?? rider?.vehicle_capacity_kilo ?? 0);
    return Number.isFinite(avail) && avail >= need;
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
        await Promise.all([loadOrders(), loadRiders()]);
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

            <DataTable :value="displayedOrders" stripedRows tableStyle="min-width: 50rem" responsiveLayout="scroll">
                <Column field="id" header="Order ID" />
                <!-- Consumer Name -->
                <Column header="Consumer">
                    <template #body="slotProps">
                        <div class="flex flex-col">
                            <span class="font-semibold">{{ slotProps.data.consumer_name || '—' }}</span>
                            <!-- CHANGED: clickable contact number -->
                            <a
                                v-if="slotProps.data.consumer_contact_no"
                                :href="telHref(slotProps.data.consumer_contact_no)"
                                class="text-xs text-blue-600 hover:underline"
                            >
                                {{ slotProps.data.consumer_contact_no }}
                            </a>
                        </div>
                    </template>
                </Column>
                <!-- NEW: Notes column -->
                <Column header="Notes" :style="{ minWidth: '200px' }">
                    <template #body="slotProps">
                        <div class="text-xs space-y-1">
                            <div v-if="slotProps.data.note_to_seller">
                                <strong class="text-gray-600">To Seller:</strong>
                                <p class="whitespace-normal">{{ slotProps.data.note_to_seller }}</p>
                            </div>
                            <div v-if="slotProps.data.delivery_instructions">
                                <strong class="text-blue-600">To Rider:</strong>
                                <p class="whitespace-normal">{{ slotProps.data.delivery_instructions }}</p>
                            </div>
                            <span v-if="!slotProps.data.note_to_seller && !slotProps.data.delivery_instructions" class="text-gray-400">—</span>
                        </div>
                    </template>
                </Column>
                <!-- Total KG -->
                <Column header="Quantity (kg)">
                    <template #body="slotProps">
                        {{ Number(slotProps.data.total_kg || 0).toFixed(3) }}
                    </template>
                </Column>
                <!-- Delivery Charge -->
                <Column header="Delivery Charge">
                    <template #body="slotProps">
                        ₱{{ getDeliveryCharge(slotProps.data).toFixed(2) }}
                    </template>
                </Column>
                <!-- Status -->
                <Column header="Status">
                    <template #body="slotProps">
                        <div class="flex items-center gap-2">
                            <span>{{ (slotProps.data.status || '').replace('_',' ') }}</span>
                            <i 
                                class="pi pi-info-circle text-blue-500 cursor-pointer" 
                                v-tooltip.top="getStatusDescription(slotProps.data.status)"
                                @click="showStatusInfo(slotProps.data.status)"
                            ></i>
                        </div>
                    </template>
                </Column>
                <!-- Rider -->
                <Column header="Rider Details">
                    <template #body="slotProps">
                        <div v-if="slotProps.data.rider_id">
                            <div class="font-semibold">{{ slotProps.data.rider_name || ('ID: ' + slotProps.data.rider_id) }}</div>
                            <!-- CHANGED: clickable rider contact -->
                            <a
                                v-if="slotProps.data.rider_contact"
                                :href="telHref(slotProps.data.rider_contact)"
                                class="text-xs text-blue-600 hover:underline"
                            >
                                {{ slotProps.data.rider_contact }}
                            </a>
                        </div>
                        <span v-else class="text-gray-400">-</span>
                    </template>
                </Column>

                <!-- NEW: Contact column with chat buttons -->
                <Column header="Contact" :style="{ minWidth: '260px' }">
                    <template #body="slotProps">
                        <div class="flex flex-wrap gap-2">
                            <Button
                                size="small"
                                label="Chat with Rider"
                                severity="info"
                                @click="openChatWith(slotProps.data, 'rider')"
                            />
                            <Button
                                size="small"
                                label="Chat with Consumer"
                                severity="success"
                                @click="openChatWith(slotProps.data, 'consumer')"
                            />
                        </div>
                    </template>
                </Column>

                <Column header="Action" :style="{ minWidth: '220px' }">
                    <template #body="slotProps">
                        <div class="flex flex-col gap-3">
                            <div class="flex gap-2">
                                <!-- SHOW ONLY: accepted -> Mark Packed, packed -> Mark Out for Delivery -->
                                <Button
                                    v-if="['accepted','packed'].includes((slotProps.data.status||'').toLowerCase())"
                                    :label="(slotProps.data.status||'').toLowerCase()==='accepted'
                                        ? 'Mark Packed'
                                        : 'Mark Out for Delivery'"
                                    :severity="(slotProps.data.status||'').toLowerCase()==='accepted'
                                        ? 'success'
                                        : 'warning'"
                                    size="small"
                                    @click="toggleStatus(slotProps.data)"
                                />
                                <!-- REMOVED: out_for_delivery -> Mark Delivered (rider only) -->
                                <Button label="View Invoice" size="small" severity="secondary" @click="openInvoice(slotProps.data)" />
                            </div>
                            <div
                                v-if="needsAssignment(slotProps.data)"
                                class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_auto] gap-2"
                            >
                                <select
                                    v-model="riderSelection[slotProps.data.id]"
                                    class="p-2 border rounded text-sm"
                                >
                                    <option :value="null" disabled>Select rider</option>
                                    <option
                                        v-for="r in riders"
                                        :key="r.rider_id"
                                        :value="r.rider_id"
                                        :disabled="!canCarry(r, slotProps.data.total_kg)"
                                    >
                                        {{ r.name || ('Rider #' + r.rider_id) }} • avail: {{ (r.available_capacity_kilo ?? r.vehicle_capacity_kilo ?? 0) }}kg
                                        <span v-if="!canCarry(r, slotProps.data.total_kg)"> (insufficient)</span>
                                    </option>
                                </select>
                                <Button
                                    size="small"
                                    :label="assigning[slotProps.data.id]
                                        ? 'Assigning…'
                                        : (String(slotProps.data.status||'').toLowerCase()==='delivery_failed' ? 'Re-Assign Rider' : 'Assign Rider')"
                                    :disabled="assigning[slotProps.data.id]"
                                    @click="assignRider(slotProps.data)"
                                />
                            </div>
                        </div>
                    </template>
                </Column>
            </DataTable>
        </div>

        <div class="flex justify-between items-center mt-6">
            <Button as="a" label="Back to Dashboard" href="adminorderreceived" />
        </div>

        <!-- Invoice Dialog -->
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
                        <div class="flex justify-between text-sm mt-1">
                            <span>Delivery Charge</span>
                            <span>₱{{ getDeliveryCharge(invoiceOrder).toFixed(2) }}</span>
                        </div>
                        <!-- CHANGED: show quality fee permanently when flag applies -->
                        <div
                            v-if="(invoiceOrder?.quality_fee_applies || ((invoiceOrder?.status||'').toLowerCase()==='delivery_failed')) && invoiceOrder?.quality_fee"
                            class="flex justify-between text-sm mt-1 text-red-600"
                        >
                            <span>Quality Fee (15%)</span>
                            <span>₱{{ parseFloat(invoiceOrder.quality_fee).toFixed(2) }}</span>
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
    </div>
</template>
