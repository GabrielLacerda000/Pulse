<template>
    <fieldset class="flex flex-col gap-2 text-sm">
        <legend class="mb-2 font-medium">O número antigo estava errado?</legend>
        <label class="flex items-start gap-2">
            <input
                type="radio"
                name="phone_correction"
                value="1"
                class="mt-0.5 accent-primary"
                checked
            />
            <span>
                Sim, nunca foi deste lead
                <span class="block text-muted-foreground">
                    A conversa antiga é desvinculada e a cadência recomeça no
                    próximo envio.
                </span>
            </span>
        </label>
        <label class="flex items-start gap-2">
            <input
                type="radio"
                name="phone_correction"
                value="0"
                class="mt-0.5 accent-primary"
            />
            <span>
                Não, o lead mudou de número
                <span class="block text-muted-foreground">
                    O histórico continua com o lead e a conversa antiga fica em
                    modo manual.
                </span>
            </span>
        </label>
        <div class="rounded-md bg-muted p-3 text-muted-foreground">
            <p class="font-medium text-foreground">Nas duas opções:</p>
            <ul class="mt-1 list-disc pl-5">
                <li>
                    Um rascunho pendente na conversa antiga é descartado, para
                    não ser enviado a quem está com o número antigo.
                </li>
                <li>
                    Campanhas já criadas continuam enviando para o número
                    antigo, porque a lista de destinatários é fixa.
                </li>
            </ul>
        </div>
    </fieldset>
</template>
