<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

defineProps<{
    active: boolean;
}>();
</script>

<template>
    <Badge v-if="active" variant="secondary">Active</Badge>
    <Badge v-else variant="outline" class="text-muted-foreground">
        Inactive
    </Badge>
</template>
