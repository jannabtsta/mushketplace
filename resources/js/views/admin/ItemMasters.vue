<script setup>
import { ref, onMounted, computed } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();
const items = ref([]);
const name = ref(''); // retained but unused (could be removed safely)
const variant = ref('');
const farmer_price = ref('0');
const selling_price = ref('0');
const loading = ref(false);
const otpLoading = ref(false);
const registerLoading = ref(false);
const loginLoading = ref(false);
const searchTerm = ref('');

// NEW: State for edit and delete dialogs
const editDialog = ref(false);
const deleteDialog = ref(false);
const itemToEdit = ref(null);
const itemToDelete = ref(null);
const editForm = ref({ id: null, name: '', variant: '', farmer_price: '0', selling_price: '0' });
const saving = ref(false);
const imageFile = ref(null); // NEW: image file state

const loadItems = async () => {
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    // Add cache-busting timestamp
    const res = await axios.get(`https://mushroom.on-forge.com/api/item-masters?_t=${Date.now()}`);
    items.value = res.data;
  } catch (e) {
    console.error(e);
    if (e.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin to manage item masters', life: 4000 });
    }
  }
};

onMounted(loadItems);

const onImageChange = (e) => {
  const files = e.target.files;
  if (files && files[0]) imageFile.value = files[0];
};

const createItem = async () => {
  try {
    loading.value = true;
    const payload = new FormData();
    payload.append('variant', variant.value);
    payload.append('farmer_price', farmer_price.value);
    payload.append('selling_price', selling_price.value);
    if (imageFile.value) payload.append('variant_image', imageFile.value);

    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.post('https://mushroom.on-forge.com/api/item-masters', payload, {
      headers: { 'Content-Type': 'multipart/form-data' }
    });

    toast.add({ severity: 'success', summary: 'Created', detail: 'Item master created', life: 3000 });
    variant.value = '';
    farmer_price.value = '0';
    selling_price.value = '0';
    imageFile.value = null;
    await loadItems();
  } catch (err) {
    console.error('Full error:', err); // DEBUG
    console.error('Error response:', err.response?.data); // DEBUG
    if (err.response?.status === 401) {
      toast.add({ severity: 'warn', summary: 'Unauthorized', detail: 'Please log in as admin', life: 4000 });
    } else {
      const errorMsg = err.response?.data?.message || err.response?.data?.errors || 'Failed to create item';
      toast.add({ severity: 'error', summary: 'Error', detail: JSON.stringify(errorMsg), life: 5000 });
    }
  } finally {
    loading.value = false;
  }
};

// NEW: Methods for edit and delete
const openEdit = (item) => {
  itemToEdit.value = item;
  // Create a copy for editing
  editForm.value = { ...item };
  editDialog.value = true;
};

const closeEdit = () => {
  editDialog.value = false;
  itemToEdit.value = null;
};

const saveItem = async () => {
  if (!itemToEdit.value) return;
  saving.value = true;
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;

    const payload = {
      name: editForm.value.name,
      variant: editForm.value.variant,
      farmer_price: editForm.value.farmer_price,
      selling_price: editForm.value.selling_price,
    };

    await axios.put(`https://mushroom.on-forge.com/api/item-masters/${itemToEdit.value.id}`, payload);
    toast.add({ severity: 'success', summary: 'Updated', detail: 'Item master updated successfully.', life: 3000 });
    closeEdit();
    await loadItems();
  } catch (err) {
    const errorMsg = err.response?.data?.message || err.response?.data?.errors || 'Failed to update item';
    toast.add({ severity: 'error', summary: 'Update Failed', detail: JSON.stringify(errorMsg), life: 5000 });
  } finally {
    saving.value = false;
  }
};

const openDelete = (item) => {
  itemToDelete.value = item;
  deleteDialog.value = true;
};

const closeDelete = () => {
  deleteDialog.value = false;
  itemToDelete.value = null;
};

const confirmDelete = async () => {
  if (!itemToDelete.value) return;
  saving.value = true;
  try {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;

    await axios.delete(`https://mushroom.on-forge.com/api/item-masters/${itemToDelete.value.id}`);
    toast.add({ severity: 'success', summary: 'Deleted', detail: 'Item master removed.', life: 3000 });
    closeDelete();
    await loadItems();
  } catch (err) {
    const errorMsg = err.response?.data?.message || 'Failed to delete item';
    toast.add({ severity: 'error', summary: 'Delete Failed', detail: errorMsg, life: 5000 });
  } finally {
    saving.value = false;
  }
};


const filteredItems = computed(() => {
  if (!searchTerm.value.trim()) return items.value;
  const q = searchTerm.value.trim().toLowerCase();
  return items.value.filter(it => {
    const idMatch = String(it.id).includes(q);
    const nameMatch = (it.name || '').toLowerCase().includes(q);
    const variantMatch = (it.variant || '').toLowerCase().includes(q);
    const farmerMatch = String(it.farmer_price ?? '').toLowerCase().includes(q);
    const sellingMatch = String(it.selling_price ?? '').toLowerCase().includes(q);
    return idMatch || nameMatch || variantMatch || farmerMatch || sellingMatch;
  });
});
</script>

<template>
  <div class="p-6 max-w-4xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Item Masters</h2>

    <div class="grid grid-cols-1 gap-4 mb-6 p-4 border rounded-lg">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="font-medium">Variant <span class="text-red-500">*</span></label>
          <input v-model="variant" placeholder="e.g., Brown, Yellow" class="p-2 border rounded w-full" required />
        </div>
        <div>
          <label class="font-medium">Farmer Price <span class="text-red-500">*</span></label>
          <input v-model="farmer_price" type="number" class="p-2 border rounded w-full" required />
        </div>
        <div>
          <label class="font-medium">Selling Price <span class="text-red-500">*</span></label>
          <input v-model="selling_price" type="number" class="p-2 border rounded w-full" required />
        </div>
        <div>
          <label class="font-medium">Variant Image</label>
          <input type="file" accept="image/*" @change="onImageChange" class="p-2 border rounded w-full" />
          <div v-if="imageFile" class="mt-2 text-xs text-gray-600">
            Selected: {{ imageFile.name }}
          </div>
        </div>
      </div>
      <button @click="createItem" :disabled="loading" class="bg-blue-600 text-white p-2 rounded mt-2">
        {{ loading ? 'Saving...' : 'Create' }}
      </button>
    </div>

    <!-- NEW: Search box -->
    <div class="mb-4">
      <input
        v-model="searchTerm"
        placeholder="Search Item Masters"
        class="w-full p-2 border rounded"
      />
    </div>

    <table class="w-full table-auto">
      <thead>
        <tr>
          <th class="p-2 text-left">ID</th>
          <th class="p-2 text-left">Name</th>
          <th class="p-2 text-left">Variant</th>
          <th class="p-2 text-left">Farmer Price</th>
          <th class="p-2 text-left">Selling Price</th>
          <th class="p-2 text-left">Image</th> <!-- NEW: Image column -->
          <th class="p-2 text-left">Actions</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="it in filteredItems" :key="it.id" class="border-t">
          <td class="p-2">{{ it.id }}</td>
          <td class="p-2">{{ it.name }}</td>
          <td class="p-2">{{ it.variant }}</td>
          <td class="p-2">₱{{ Number(it.farmer_price).toFixed(2) }}</td>
          <td class="p-2">₱{{ Number(it.selling_price).toFixed(2) }}</td>
          <td class="p-2">
            <img v-if="it.variant_image_url" :src="it.variant_image_url" alt="Variant Image" class="w-12 h-12 object-cover rounded" />
            <span v-else class="text-xs text-gray-400">No image</span>
          </td>
          <td class="p-2 flex gap-2">
              <button @click="openEdit(it)" class="px-3 py-1 text-sm bg-yellow-500 text-white rounded hover:bg-yellow-600">Edit</button>
              <button @click="openDelete(it)" class="px-3 py-1 text-sm bg-red-600 text-white rounded hover:bg-red-700">Delete</button>
          </td>
        </tr>
        <tr v-if="filteredItems.length === 0">
          <td colspan="7" class="p-4 text-center text-gray-500">No matches found</td>
        </tr>
      </tbody>
    </table>

    <!-- NEW: Edit Dialog -->
    <Dialog v-model:visible="editDialog" modal header="Edit Item Master" :style="{ width: '30rem' }" :closable="!saving">
        <div class="space-y-4 p-4">
            <div>
                <label class="block font-medium mb-1">Name</label>
                <input v-model="editForm.name" class="w-full p-2 border rounded" />
            </div>
            <div>
                <label class="block font-medium mb-1">Variant</label>
                <input v-model="editForm.variant" class="w-full p-2 border rounded" />
            </div>
            <div>
                <label class="block font-medium mb-1">Farmer Price</label>
                <input v-model="editForm.farmer_price" type="number" class="w-full p-2 border rounded" />
            </div>
            <div>
                <label class="block font-medium mb-1">Selling Price</label>
                <input v-model="editForm.selling_price" type="number" class="w-full p-2 border rounded" />
            </div>
        </div>
        <template #footer>
            <button @click="closeEdit" class="px-4 py-2 rounded border mr-2" :disabled="saving">Cancel</button>
            <button @click="saveItem" class="px-4 py-2 rounded bg-blue-600 text-white" :disabled="saving">
                {{ saving ? 'Saving...' : 'Save Changes' }}
            </button>
        </template>
    </Dialog>

    <!-- NEW: Delete Confirmation Dialog -->
    <Dialog v-model:visible="deleteDialog" modal header="Confirm Deletion" :style="{ width: '25rem' }" :closable="!saving">
        <p class="p-4">Are you sure you want to delete item "{{ itemToDelete?.name }}"? This action cannot be undone.</p>
        <template #footer>
            <button @click="closeDelete" class="px-4 py-2 rounded border mr-2" :disabled="saving">Cancel</button>
            <button @click="confirmDelete" class="px-4 py-2 rounded bg-red-600 text-white" :disabled="saving">
                {{ saving ? 'Deleting...' : 'Delete' }}
            </button>
        </template>
    </Dialog>

    <!-- Loading dialog removed; button state still reflects processing -->
  </div>
</template>
