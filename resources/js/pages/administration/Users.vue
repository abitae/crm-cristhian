<script setup lang="ts">
import CommercialPanel from '@/components/CommercialPanel.vue';
import CrmAdministration from '@/components/CrmAdministration.vue';
import type { AdminUser } from '@/components/CrmAdministration.vue';

defineProps<{ users: AdminUser[] }>();
</script>

<template>
    <CommercialPanel administration="Usuarios">
        <CrmAdministration section="users" :users="users" />
    </CommercialPanel>
</template>
