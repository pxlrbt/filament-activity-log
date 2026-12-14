<?php

namespace pxlrbt\FilamentActivityLog\Pages;

use Exception;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Tables\Enums\PaginationMode;
use Illuminate\Support\Collection;
use Livewire\WithPagination;
use pxlrbt\FilamentActivityLog\Pages\Concerns\CanPaginate;

abstract class ListActivitiesBySubject extends Page implements HasForms
{
    use CanPaginate;
    use InteractsWithFormActions;
    use InteractsWithRecord;
    use WithPagination;

    protected string $view = 'filament-activity-log::pages.list-activities-by-subject';

    /** @var array<class-string, Collection<string, string>> */
    protected static array $fieldLabelMaps = [];

    public function mount($record)
    {
        $this->record = $this->resolveRecord($record);
        $this->recordsPerPage = $this->getDefaultRecordsPerPageSelectOption();
    }

    public function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? __('filament-activity-log::activities.breadcrumb');
    }

    public function getTitle(): string
    {
        return __('filament-activity-log::activities.title', ['record' => $this->getRecordTitle()]);
    }

    public function getActivities()
    {
        return $this->paginateQuery(
            $this->record->activitiesAsSubject()->with('causer')->latest()->getQuery()
        );
    }

    public function getPaginationMode(): PaginationMode
    {
        return PaginationMode::Default;
    }

    public function getFieldLabel(string $name): string
    {
        // One map per resource: subclasses share this static property, so an unkeyed cache
        // would hand every page the labels of whichever resource was rendered first.
        $resourceClass = static::getResource();

        static::$fieldLabelMaps[$resourceClass] ??= $this->createFieldLabelMap();

        return static::$fieldLabelMaps[$resourceClass][$name] ?? $name;
    }

    protected function createFieldLabelMap(): Collection
    {
        $schema = static::getResource()::form(new Schema($this));

        $components = collect($schema->getComponents());
        $extracted = collect();

        while (($component = $components->shift()) !== null) {
            if ($component instanceof Field || $component instanceof MorphToSelect) {
                $extracted->push($component);

                continue;
            }

            $children = $component->getChildComponents();

            if (count($children) > 0) {
                $components = $components->merge($children);

                continue;
            }

            $extracted->push($component);
        }

        return $extracted
            ->filter(fn ($field) => $field instanceof Field)
            ->mapWithKeys(fn (Field $field) => [
                $field->getName() => $field->getLabel(),
            ]);
    }

    public function canRestoreActivity(): bool
    {
        return static::getResource()::canRestore($this->record);
    }

    public function restoreActivity(int|string $key)
    {
        if (! $this->canRestoreActivity()) {
            abort(403);
        }

        $activity = $this->record->activitiesAsSubject()
            ->whereKey($key)
            ->first();

        $oldAttributes = data_get($activity, 'attribute_changes.old');

        if ($oldAttributes === null) {
            $this->sendRestoreFailureNotification();

            return;
        }

        try {
            $this->record->update($oldAttributes);

            $this->sendRestoreSuccessNotification();
        } catch (Exception $e) {
            $this->sendRestoreFailureNotification($e->getMessage());
        }
    }

    protected function sendRestoreSuccessNotification(): Notification
    {
        return Notification::make()
            ->title(__('filament-activity-log::activities.events.restore_successful'))
            ->success()
            ->send();
    }

    protected function sendRestoreFailureNotification(?string $message = null): Notification
    {
        return Notification::make()
            ->title(__('filament-activity-log::activities.events.restore_failed'))
            ->body($message)
            ->danger()
            ->send();
    }
}
