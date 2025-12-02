<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import { useRouter } from 'vue-router';

const router = useRouter();
const toast = useToast();
const refunds = ref([]);
const loading = ref(false);
const initialLoaded = ref(false);
const filterStatus = ref('pending');
let pollTimer = null;

const setAuth = () => {
  const t = localStorage.getItem('token');
  if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
  else delete axios.defaults.headers.common['Authorization'];
};

const loadRefunds = async () => {
  try {
    if (!initialLoaded.value) loading.value = true;
    setAuth();
    const res = await axios.get(`http://127.0.0.1:8000/api/admin/refunds?status=${filterStatus.value}`);
    const newData = res.data || [];
    refunds.value = newData;
    if (!initialLoaded.value) {
      initialLoaded.value = true;
      loading.value = false;
    }
  } catch (e) {
    if (!initialLoaded.value) loading.value = false;
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load refunds', life: 3000 });
  }
};

const decide = async (r, decision) => {
  try {
    setAuth();
    await axios.post(`http://127.0.0.1:8000/api/admin/orders/${r.id}/refund-decision`, { decision });
    toast.add({ severity: 'success', summary: 'Updated', detail: `Refund ${decision}`, life: 2000 });
    loadRefunds();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Failed', life: 3000 });
  }
};

// NEW: revert refund to return order to admin/order-status
const revertRefund = async (r) => {
  try {
    setAuth();
    await axios.post(`http://127.0.0.1:8000/api/admin/orders/${r.id}/refund-revert`);
    // CHANGED: reflect status set to pending
    toast.add({ severity: 'success', summary: 'Reverted', detail: `Order #${r.id} set to Pending and returned to Order Status`, life: 2000 });
    loadRefunds();
  } catch (e) {
    toast.add({ severity: 'error', summary: 'Error', detail: e.response?.data?.message || 'Failed to revert', life: 3000 });
  }
};

const openChat = (r) => {
  window.dispatchEvent(new CustomEvent('open-chat', { detail: { orderId: r.id } }));
};

const evidenceUrl = (p) => {
  if (!p) return '';
  if (/^https?:\/\//i.test(p)) return p;
  if (p.startsWith('storage/')) return `http://127.0.0.1:8000/${p}`;
  if (p.startsWith('refund_evidence/')) return `http://127.0.0.1:8000/storage/${p}`;
  return `http://127.0.0.1:8000/${p.replace(/^\/+/, '')}`;
};

onMounted(() => {
  loadRefunds();
  pollTimer = setInterval(loadRefunds, 5000);
});
onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
  <div class="p-6 max-w-7xl mx-auto bg-white rounded shadow">
    <h2 class="text-2xl font-bold mb-4">Refund Requests</h2>

    <div class="flex gap-2 mb-4">
      <select v-model="filterStatus" @change="loadRefunds" class="border rounded p-2 text-sm">
        <option value="pending">Pending</option>
        <option value="approved">Approved</option>
        <option value="denied">Denied</option>
        <option value="all">All</option>
      </select>
    </div>

    <div v-if="loading && !initialLoaded" class="py-8 text-center text-gray-500">Loading...</div>
    <div v-else-if="initialLoaded && refunds.length === 0" class="py-8 text-center text-gray-500">No refunds found.</div>

    <div v-else class="space-y-4">
      <div v-for="r in refunds" :key="r.id" class="border rounded p-4">
        <div class="flex justify-between items-start">
          <div>
            <div class="font-semibold">Order #{{ r.id }}</div>
            <div class="text-xs text-gray-600">{{ new Date(r.updated_at || r.created_at).toLocaleString() }}</div>
            <div class="mt-1 text-sm">
              <span class="font-semibold">Status:</span> {{ r.refund_status }}
            </div>
            <div class="mt-1 text-sm">
              <span class="font-semibold">Amount:</span> ₱{{ (parseFloat(r.total_amount) + parseFloat(r.delivery_charge || 0)).toFixed(2) }}
            </div>
            <div class="mt-1 text-sm">
              <span class="font-semibold">Consumer:</span> {{ r.consumer_name }} ({{ r.consumer_email }}) <span v-if="r.consumer_contact_no">({{ r.consumer_contact_no }})</span>
            </div>
            <div class="mt-1 text-sm">
              <span class="font-semibold">Address:</span> {{ r.consumer_address || '—' }}
            </div>
            <div class="mt-2 text-sm">
              <span class="font-semibold">Reason:</span> {{ r.refund_reason }}
            </div>
            <div class="flex gap-2 mt-2 flex-wrap" v-if="r.refund_evidence && r.refund_evidence.length">
              <img v-for="(img,i) in r.refund_evidence"
                   :key="i"
                   :src="evidenceUrl(img)"
                   class="w-20 h-20 object-cover border rounded" />
            </div>
          </div>
          <div class="flex flex-col gap-2">
            <Button
              label="Approve"
              size="small"
              severity="success"
              @click="decide(r,'approve')"
              v-if="r.refund_status==='pending'"
            />
            <Button
              label="Reject"
              size="small"
              severity="danger"
              @click="decide(r,'deny')"
              v-if="r.refund_status==='pending'"
            />
            <!-- NEW: Revert Order always available to clear refund and return to Order Status -->
            <Button
              label="Revert Order"
              size="small"
              severity="warning"
              @click="revertRefund(r)"
            />
            <Button
              label="Chat"
              size="small"
              severity="info"
              icon="pi pi-comments"
              @click="openChat(r)"
            />
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
/* minimal */
</style>
