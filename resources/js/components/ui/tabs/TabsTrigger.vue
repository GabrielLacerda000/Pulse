<script setup lang="ts">
import type { TabsTriggerProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsTrigger, useForwardProps } from "reka-ui"
import { cn } from "@/lib/utils"

const props = defineProps<TabsTriggerProps & { class?: HTMLAttributes["class"] }>()

const delegatedProps = reactiveOmit(props, "class")
const forwardedProps = useForwardProps(delegatedProps)
</script>

<template>
  <TabsTrigger
    data-slot="tabs-trigger"
    v-bind="forwardedProps"
    :class="cn(
      'text-muted-foreground -mb-px inline-flex min-h-11 shrink-0 items-center gap-2 border-b-[3px] border-transparent px-4 text-[15px] font-[650] whitespace-nowrap transition-colors outline-none',
      'hover:text-foreground focus-visible:ring-ring focus-visible:ring-2 focus-visible:ring-inset data-[state=active]:border-primary data-[state=active]:text-action-text disabled:pointer-events-none disabled:opacity-50',
      props.class,
    )"
  >
    <slot />
  </TabsTrigger>
</template>
