@php($color = ['pending' => 'amber', 'aktif' => 'green', 'ditolak' => 'red'][$status] ?? 'zinc')
<flux:badge size="sm" :color="$color">{{ __(ucfirst($status)) }}</flux:badge>