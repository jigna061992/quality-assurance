<x-layouts.app :title="$machineGroup->exists ? 'Edit '.$machineGroup->label() : 'New machine group'">
    <x-masters.form :record="$machineGroup" prefix="machine-groups" />
</x-layouts.app>
