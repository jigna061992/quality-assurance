@php($button = 'cursor-pointer rounded-md p-1.5 text-muted hover:bg-line/60 hover:text-ink focus-visible:outline-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-30')
<tr>
    <td class="numeric font-medium" data-cell="number"></td>
    <td class="md:min-w-40"><span class="font-medium" data-cell="process"></span> <span class="inline-block rounded-full bg-warning/10 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-warning" data-cell="problem" hidden></span><p class="text-xs text-muted md:hidden" data-cell="group-small"></p><p class="text-xs text-muted md:hidden" data-cell="times-small"></p></td>
    <td class="hidden min-w-32 md:table-cell" data-cell="group"></td>
    <td class="hidden min-w-32 md:table-cell"><span data-cell="type"></span><p class="text-xs text-muted empty:hidden" data-cell="machine"></p></td>
    <td class="numeric max-md:hidden" data-cell="setup"></td>
    <td class="numeric max-md:hidden"><span data-cell="run"></span><p class="text-xs text-muted empty:hidden" data-cell="batch"></p></td>
    <td class="max-md:hidden" data-cell="inspection"></td>
    <td class="actions">
        <div class="-my-1.5 flex items-center gap-0.5">
            <button type="button" class="{{ $button }}" data-operation="edit" title="Edit"><x-icon name="pencil" size="size-4" /></button>
            <button type="button" class="{{ $button }}" data-operation="up" title="Move up"><x-icon name="arrow-up" size="size-4" /></button>
            <button type="button" class="{{ $button }}" data-operation="down" title="Move down"><x-icon name="arrow-down" size="size-4" /></button>
            <button type="button" class="{{ $button }} hover:text-danger" data-operation="delete" title="Delete"><x-icon name="trash-2" size="size-4" /></button>
        </div>
    </td>
</tr>
