<?php

namespace App\Customer\Members;

/**
 * A state or federal territory of Malaysia, where a Member's delivery address is (HITL 11).
 */
enum MalaysianState: string
{
    case Johor = 'johor';
    case Kedah = 'kedah';
    case Kelantan = 'kelantan';
    case Melaka = 'melaka';
    case NegeriSembilan = 'negeri_sembilan';
    case Pahang = 'pahang';
    case Penang = 'penang';
    case Perak = 'perak';
    case Perlis = 'perlis';
    case Sabah = 'sabah';
    case Sarawak = 'sarawak';
    case Selangor = 'selangor';
    case Terengganu = 'terengganu';
    case KualaLumpur = 'kuala_lumpur';
    case Labuan = 'labuan';
    case Putrajaya = 'putrajaya';

    /**
     * Its name, as the export writes it (the pages word it themselves).
     */
    public function label(): string
    {
        return match ($this) {
            self::NegeriSembilan => 'Negeri Sembilan',
            self::Penang => 'Pulau Pinang',
            self::KualaLumpur => 'Kuala Lumpur',
            default => ucfirst($this->value),
        };
    }
}
