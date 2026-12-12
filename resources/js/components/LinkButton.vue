<script setup lang="ts">
import { Button } from '@/components/ui/button';

/**
 * A button that reads as a link, with a 44px target. The negative margin keeps
 * the surrounding spacing of a line of text. Takes the props of `Button`
 * (`as-child`, `type`) and its events.
 */
</script>

<template>
    <Button variant="link" class="-my-3 h-auto min-h-11 p-0">
        <slot />
    </Button>
</template>
