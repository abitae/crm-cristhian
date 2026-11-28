<script setup lang="ts">
import CommercialPanel from '@/components/CommercialPanel.vue';
import CrmAdministration from '@/components/CrmAdministration.vue';
import type { AdminTeam } from '@/components/CrmAdministration.vue';

defineProps<{ teams: AdminTeam[] }>();
</script>

<template>
    <CommercialPanel administration="Equipos">
        <CrmAdministration section="teams" :teams="teams" />
    </CommercialPanel>
</template>
