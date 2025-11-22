<script setup>
import { ref, onMounted, computed } from 'vue';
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

const loadOrders = async () => {
    try {
        const token = localStorage.getItem('token');
        if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
        else delete axios.defaults.headers.common['Authorization'];

        const res = await axios.get('http://127.0.0.1:8000/api/admin/orders');
        // CHANGED: normalize items, total_kg and delivery charge fallback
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
        products.value = rows;
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load orders', life: 3000 });
    }
};

onMounted(() => {
    loadOrders();
    loadItemMasters();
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
    if (['pending','paid','awaiting_verification'].includes(cur)) next = 'packed';
    else if (cur === 'accepted') next = 'out_for_delivery';
    else if (cur === 'out_for_delivery') next = 'delivered';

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

const openInvoice = (order) => {
    invoiceOrder.value = order;
    showInvoiceDialog.value = true;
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
    return orderSubtotal(order) + getDeliveryCharge(order);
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
                        {{ slotProps.data.consumer_name || '—' }}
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
                        {{ (slotProps.data.status || '').replace('_',' ') }}
                    </template>
                </Column>
                <!-- Rider -->
                <Column field="rider_id" header="Rider's ID" />

                <Column header="Action" :style="{ minWidth: '220px' }">
                    <template #body="slotProps">
                        <div class="flex gap-2">
                            <Button
                                v-if="['pending','paid','awaiting_verification','accepted','out_for_delivery'].includes((slotProps.data.status||'').toLowerCase())"
                                :label="(slotProps.data.status||'').toLowerCase()==='accepted'
                                    ? 'Mark Out for Delivery'
                                    : (slotProps.data.status||'').toLowerCase()==='out_for_delivery'
                                        ? 'Mark Delivered'
                                        : 'Mark Packed'"
                                :severity="(slotProps.data.status||'').toLowerCase()==='accepted'
                                    ? 'warning'
                                    : (slotProps.data.status||'').toLowerCase()==='out_for_delivery'
                                        ? 'info'
                                        : 'success'"
                                size="small"
                                @click="toggleStatus(slotProps.data)"
                            />
                            <Button label="View Invoice" size="small" severity="secondary" @click="openInvoice(slotProps.data)" />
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
                        <!-- FIX: use consumer_name from API, fallback to nested if present -->
                        <p class="font-semibold">{{ invoiceOrder?.consumer_name || (invoiceOrder?.consumer?.name) || '-' }}</p>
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
