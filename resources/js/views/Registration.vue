<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref } from 'vue';

import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Checkbox from 'primevue/checkbox';
import Toast from 'primevue/toast';
import FileUpload from 'primevue/fileupload';
import Button from 'primevue/button';

const email = ref('');
const address = ref('');
const contact_num = ref('');
const role = ref(null);
const checked = ref(false);

const roles = ref([
    { label: 'Farmer', value: 'farmer' },
    { label: 'Consumer', value: 'consumer' },
    { label: 'Admin', value: 'admin' }
]);

function onAdvancedUpload(event) {
    // Implement your upload logic here
    console.log('Upload event:', event);
}
</script>

<template>
    <FloatingConfigurator />
    <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
        <!-- Horizontal flex layout -->
        <div class="flex flex-row gap-12 items-start justify-center">
            <!-- FORM Container (Left) -->
            <div class="flex flex-col items-center justify-center">
                <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
                    <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
                        <div class="text-center mb-8">
                            <h2>🍄</h2>
                            <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Welcome to Mushketplace!</div>
                            <span class="text-muted-color font-medium">Sign in to continue</span>
                        </div>

                        <div>
                            <label for="business_name" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Business Name</label>
                            <InputText id="business_name" type="text" placeholder="Business Name (if applicable)" class="w-full md:w-[30rem] mb-8" v-model="email" />

                            <label for="address" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Address</label>
                            <InputText id="address" type="text" placeholder="Address" class="w-full md:w-[30rem] mb-8" v-model="address" />

                            <label for="contact_num" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Contact Number</label>
                            <InputText id="contact_num" type="text" placeholder="Contact Number" class="w-full md:w-[30rem] mb-8" v-model="contact_num" />

                            <div class="card flex justify-center mb-8">
                                <Select v-model="role" :options="roles" optionLabel="label" optionValue="value" placeholder="Select Account Type" class="w-full md:w-56" />
                            </div>

                            <div class="flex items-center justify-between mt-2 mb-8 gap-8">
                                <div class="flex items-center">
                                    <Checkbox v-model="checked" id="rememberme1" binary class="mr-2" />
                                    <label for="rememberme1">Remember me</label>
                                </div>
                                <span class="font-medium no-underline ml-2 text-right cursor-pointer text-primary"> Forgot password? </span>
                            </div>

                            <Button label="Sign In" class="w-full" as="router-link" to="/" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- UPLOAD Container (Right) -->
            <div class="flex flex-col items-center justify-center">
                <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
                    <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
                        <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Upload Valid Government ID</h3>
                        <div class="card mb-6 w-full max-w-sm">
                            <Toast />
                            <FileUpload name="gov_id" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                                <template #empty>
                                    <span>Drag and drop files here or click to upload.</span>
                                </template>
                            </FileUpload>
                        </div>

                        <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Upload a selfie with Valid ID and your Farm at your background</h3>
                        <div class="card mb-6 w-full max-w-sm">
                            <Toast />
                            <FileUpload name="selfie_farm" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                                <template #empty>
                                    <span>Drag and drop files here or click to upload.</span>
                                </template>
                            </FileUpload>
                        </div>

                        <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Image of your Farm and harvested oyster mushroom</h3>
                        <div class="card w-full max-w-sm">
                            <Toast />
                            <FileUpload name="farm_harvest" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                                <template #empty>
                                    <span>Drag and drop files here or click to upload.</span>
                                </template>
                            </FileUpload>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.pi-eye {
    transform: scale(1.6);
    margin-right: 1rem;
}

.pi-eye-slash {
    transform: scale(1.6);
    margin-right: 1rem;
}
</style>
