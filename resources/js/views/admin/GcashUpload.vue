<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();
const file = ref(null);
const uploading = ref(false);

const token = localStorage.getItem('token');
if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
else delete axios.defaults.headers.common['Authorization'];

const onFileChange = (e) => {
  file.value = e.target.files[0];
};

const upload = async () => {
  if (!file.value) {
    toast.add({ severity: 'warn', summary: 'No file', detail: 'Please choose a QR image' });
    return;
  }
  try {
    uploading.value = true;
    const fd = new FormData();
    fd.append('qr', file.value);
    const res = await axios.post('/api/gcash/upload', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    toast.add({ severity: 'success', summary: 'Uploaded', detail: res.data.message || 'QR uploaded' });
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: err.response?.data?.message || 'Upload failed' });
  } finally {
    uploading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-3xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold mb-4">Upload GCash QR (Superadmin)</h2>
    <div class="mb-4">
      <input type="file" accept="image/*" @change="onFileChange" />
    </div>
    <div class="flex gap-3">
      <button class="bg-green-600 text-white px-4 py-2 rounded" @click="upload" :disabled="uploading">
        {{ uploading ? 'Uploading...' : 'Upload' }}
      </button>
    </div>
    <Dialog v-model:visible="uploading" modal :closable="false" header="Uploading">
      <div class="flex justify-center p-6">
        <ProgressSpinner strokeWidth="4" style="width:46px;height:46px" />
      </div>
    </Dialog>
  </div>
</template>

<style scoped>
</style>
