<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { useRouter } from 'vue-router';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import { useLayout } from '@/layout/composables/layout'; // + ensure sidebar open on admin

const { layoutState } = useLayout(); // + layout state

const router = useRouter();
const toast = useToast();

const totals = ref([]);
const history = ref([]);
const loading = ref(false);
const items = ref([]);
const farmers = ref([]);
const editDialogVisible = ref(false);
const deleteDialogVisible = ref(false);
const editSaving = ref(false);
const deleteSaving = ref(false);
const targetStock = ref(null);
const editForm = reactive({ item_id: null, qty: '', farmer_id: null });

const loadDashboard = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.get('http://127.0.0.1:8000/api/stocks');
    totals.value = res.data.totals || [];
    history.value = res.data.history || [];
  } catch (err) {
    console.error('Failed to load dashboard', err);
    if (err.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin', life: 4000 });
    } else {
      toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load dashboard', life: 4000 });
    }
  } finally {
    loading.value = false;
  }
};

const loadReferenceData = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const [itemsRes, farmersRes] = await Promise.all([
      axios.get('http://127.0.0.1:8000/api/item-masters'),
      axios.get('http://127.0.0.1:8000/api/farmer-details')
    ]);
    items.value = itemsRes.data;
    farmers.value = farmersRes.data;
  } catch (err) {
    console.error('Failed to load reference data', err);
  }
};

onMounted(() => {
  // Ensure left sidebar is shown on admin home
  layoutState.staticMenuDesktopInactive = false;
});

onMounted(loadDashboard);
onMounted(loadReferenceData);

// add: simple polling
let dashTimer = null;
onMounted(() => {
  dashTimer = setInterval(loadDashboard, 5000); // 5s
});

// clear when component is destroyed
onUnmounted(() => {
  if (dashTimer) clearInterval(dashTimer);
});

const cards = [
  { label: 'Add Farmer', route: '/admin/farmer-details/add', color: 'bg-green-500' },
  { label: 'Add Stock', route: '/admin/addstock', color: 'bg-blue-500' },
  { label: 'Add Rider Referral', route: '/admin/rider-referral', color: 'bg-purple-500' },
  { label: 'Add Item Variants', route: '/admin/item-masters', color: 'bg-orange-500' }
];

function go(route) {
  router.push(route);
}

const selectedEditItem = computed(() => items.value.find(i => i.id === editForm.item_id) || null);
const editPricePerKg = computed(() => Number(selectedEditItem.value?.farmer_price || 0));
const editTotalSalesPreview = computed(() => {
  const qty = Number(editForm.qty) || 0;
  return (qty * editPricePerKg.value).toFixed(2);
});

const openEdit = (entry) => {
  targetStock.value = entry;
  editForm.item_id = entry.item_id || entry.item_master?.id || entry.itemMaster?.id || null;
  editForm.qty = entry.qty;
  editForm.farmer_id = entry.farmer_id || entry.farmer?.id || null;
  editDialogVisible.value = true;
};

const submitEdit = async () => {
  if (!targetStock.value) return;
  editSaving.value = true;
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    await axios.put(`http://127.0.0.1:8000/api/stocks/${targetStock.value.id}`, {
      qty: editForm.qty,
      item_id: editForm.item_id,
      farmer_id: editForm.farmer_id
    });
    toast.add({ severity: 'success', summary: 'Updated', detail: 'Stock updated', life: 3000 });
    editDialogVisible.value = false;
    await loadDashboard();
  } catch (err) {
    const msg = err.response?.data?.errors || err.message;
    toast.add({ severity: 'error', summary: 'Update failed', detail: JSON.stringify(msg), life: 4000 });
  } finally {
    editSaving.value = false;
  }
};

const openDelete = (entry) => {
  targetStock.value = entry;
  deleteDialogVisible.value = true;
};

const confirmDelete = async () => {
  if (!targetStock.value) return;
  deleteSaving.value = true;
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    await axios.delete(`http://127.0.0.1:8000/api/stocks/${targetStock.value.id}`);
    toast.add({ severity: 'success', summary: 'Deleted', detail: 'Stock removed', life: 3000 });
    deleteDialogVisible.value = false;
    await loadDashboard();
  } catch (err) {
    toast.add({ severity: 'error', summary: 'Delete failed', detail: err.response?.data?.message || err.message, life: 4000 });
  } finally {
    deleteSaving.value = false;
  }
};
</script>

<template>
  <div class="p-8">
    <h1 class="text-3xl font-bold mb-6">Admin Dashboard</h1>

    <!-- LOW STOCK WARNING -->
    <div v-if="totals.some(t => Number(t.total_qty) < 5)" class="mb-4">
      <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded flex flex-col gap-1">
        <span class="font-bold">Low Stock Alert:</span>
        <span v-for="t in totals.filter(t => Number(t.total_qty) < 5)" :key="t.item_id">
          {{ t.item_name || t.item_variant || '—' }}: {{ Number(t.total_qty).toFixed(3) }} kg left (below minimum 5kg)
        </span>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
      <div v-for="c in cards" :key="c.route" class="cursor-pointer transform transition hover:scale-105" @click="go(c.route)">
        <div :class="`${c.color} text-white rounded-xl p-6 shadow-lg animate-fade-in-up`">
          <div class="text-xl font-semibold">{{ c.label }}</div>
          <div class="mt-4 opacity-90">Click to manage</div>
        </div>
      </div>
    </div>

    <h2 class="text-2xl font-semibold mb-4">Total Stocks by Variant</h2>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-8">
      <div v-for="t in totals" :key="t.item_id" class="p-4 bg-white rounded-lg shadow">
        <div class="text-lg font-medium">{{ t.item_name || t.item_variant || '—' }}</div>
        <div class="text-sm text-gray-600">{{ t.item_variant ? `Variant: ${t.item_variant}` : '' }}</div>
        <div class="mt-3 text-2xl font-bold">{{ Number(t.total_qty).toFixed(3) }} kg</div>
      <!-- <div class="text-sm text-gray-500">Total sales: ₱{{ Number(t.total_sales).toFixed(2) }}</div> --> 
      </div>
    </div>

    <h2 class="text-2xl font-semibold mb-4">Stock History</h2>
    <div class="overflow-auto bg-white rounded-lg shadow">
      <table class="min-w-full">
        <thead class="bg-gray-100">
          <tr>
            <th class="p-3 text-left">ID</th>
            <th class="p-3 text-left">Item</th>
            <th class="p-3 text-left">Variant</th>
            <th class="p-3 text-left">Image</th> <!-- NEW: Image column -->
            <th class="p-3 text-left">Qty (kg)</th>
            <th class="p-3 text-left">Total Sales (₱)</th>
            <th class="p-3 text-left">Farmer</th>
            <th class="p-3 text-left">Added At</th>
            <th class="p-3 text-left">Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="h in history" :key="h.id" class="border-t">
            <td class="p-3">{{ h.id }}</td>
            <td class="p-3">{{ h.item_master?.name || h.itemMaster?.name || '—' }}</td>
            <td class="p-3">{{ h.item_master?.variant || h.itemMaster?.variant || '—' }}</td>
            <td class="p-3">
              <img
                v-if="h.item_master?.variant_image_path || h.itemMaster?.variant_image_path"
                :src="h.item_master?.variant_image_path
                  ? h.item_master?.variant_image_path.startsWith('storage/')
                    ? `/${h.item_master.variant_image_path}`
                    : h.item_master.variant_image_path
                  : h.itemMaster?.variant_image_path
                    ? h.itemMaster.variant_image_path.startsWith('storage/')
                      ? `/${h.itemMaster.variant_image_path}`
                      : h.itemMaster.variant_image_path
                    : ''"
                alt="Variant Image"
                class="w-12 h-12 object-cover rounded"
              />
              <span v-else class="text-xs text-gray-400">No image</span>
            </td>
            <td class="p-3">{{ Number(h.qty).toFixed(3) }}</td>
            <td class="p-3">₱{{ Number(h.total_sales).toFixed(2) }}</td>
            <td class="p-3">{{ h.farmer?.business_name || h.farmer_id || '—' }}</td>
            <td class="p-3">{{ new Date(h.created_at).toLocaleString() }}</td>
            <td class="p-3 flex gap-2">
              <button class="px-3 py-1 rounded bg-blue-500 text-white text-sm" @click="openEdit(h)">Edit</button>
              <button class="px-3 py-1 rounded bg-red-500 text-white text-sm" @click="openDelete(h)">Delete</button>
            </td>
          </tr>
          <tr v-if="history.length === 0">
            <td class="p-3" colspan="9">No history found.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <Dialog v-model:visible="editDialogVisible" modal header="Edit Stock Entry" :closable="!editSaving">
      <div class="space-y-4">
        <div>
          <label class="block text-sm font-medium mb-1">Item Variant</label>
          <select v-model="editForm.item_id" class="w-full border rounded p-2">
            <option v-for="item in items" :key="item.id" :value="item.id">
              {{ item.name || item.variant }} — ₱{{ item.farmer_price }}
            </option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium mb-1">Farmer</label>
          <select v-model="editForm.farmer_id" class="w-full border rounded p-2">
            <option :value="null">Unassigned</option>
            <option v-for="f in farmers" :key="f.id" :value="f.id">{{ f.business_name || f.id }}</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium mb-1">Quantity (kg)</label>
          <input v-model="editForm.qty" type="number" min="0.001" step="0.001" class="w-full border rounded p-2" />
        </div>
        <div class="text-sm text-gray-600">
          Total Sales Preview: ₱{{ editTotalSalesPreview }}
        </div>
      </div>
      <template #footer>
        <button class="px-4 py-2 rounded border mr-2" :disabled="editSaving" @click="editDialogVisible = false">Cancel</button>
        <button class="px-4 py-2 rounded bg-blue-600 text-white" :disabled="editSaving" @click="submitEdit">
          {{ editSaving ? 'Saving...' : 'Save Changes' }}
        </button>
      </template>
    </Dialog>

    <Dialog v-model:visible="deleteDialogVisible" modal header="Delete Stock Entry" :closable="!deleteSaving">
      <p class="mb-4 text-sm">
        Permanently delete stock #{{ targetStock?.id }}? This action cannot be undone.
      </p>
      <template #footer>
        <button class="px-4 py-2 rounded border mr-2" :disabled="deleteSaving" @click="deleteDialogVisible = false">Cancel</button>
        <button class="px-4 py-2 rounded bg-red-600 text-white" :disabled="deleteSaving" @click="confirmDelete">
          {{ deleteSaving ? 'Deleting...' : 'Delete' }}
        </button>
      </template>
    </Dialog>
  </div>
</template>

<style scoped>
.animate-fade-in-up {
  animation: fadeInUp 400ms ease both;
}
@keyframes fadeInUp {
  from { transform: translateY(8px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}
</style>
