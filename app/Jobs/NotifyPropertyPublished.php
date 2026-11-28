<?php
namespace App\Jobs;
use App\Models\Property;
use App\Services\Search\PropertyAlertService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class NotifyPropertyPublished implements ShouldQueue
{
    use Queueable;
    public int $tries=3;
    public int $backoff=30;
    public function __construct(public int $propertyId,public array $drops,public string $eventKey) { $this->afterCommit(); }
    public function handle(PropertyAlertService $alerts): void
    {
        $property=Property::visible()->find($this->propertyId);
        if ($property) $alerts->published($property,$this->drops,$this->eventKey);
    }
}
