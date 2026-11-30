<?php

use App\Models\Project;
use App\Models\Task;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new class extends Component
{
    #[Layout('layouts.app')]

    public ?int $selectedProjectId = null;
    public string $projectSearch = '';
    public string $taskSearch = '';
    public string $taskStatusFilter = 'all';

    // Campos do formulário de Criar Projeto
    public string $project_name = '';
    public string $client_name = '';
    public string $description = '';
    public string $hourly_rate = '100.00';
    public string $project_status = 'draft';

    // Campos do formulário de Editar Projeto
    public ?int $editingProjectId = null;
    public string $edit_project_name = '';
    public string $edit_client_name = '';
    public string $edit_description = '';
    public string $edit_hourly_rate = '100.00';
    public string $edit_project_status = 'draft';

    // Campos do formulário de Criar Tarefa
    public string $task_name = '';
    public string $task_description = '';
    public string $estimated_hours = '1.00';
    public string $task_status = 'pending';

    // Campos do formulário de Editar Tarefa
    public ?int $editingTaskId = null;
    public string $edit_task_name = '';
    public string $edit_task_description = '';
    public string $edit_estimated_hours = '1.00';
    public string $edit_task_status = 'pending';

    public function mount(): void
    {
        $firstProject = Project::query()->latest()->first();
        if ($firstProject) {
            $this->selectedProjectId = $firstProject->id;
            $this->hourly_rate = (string) $firstProject->hourly_rate;
            $this->project_status = (string) $firstProject->status;
        }
    }

    #[Computed]
    public function projects()
    {
        $query = Project::query()->with('tasks')->latest();

        $term = trim($this->projectSearch);
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('project_name', 'like', "%{$term}%")
                  ->orWhere('client_name', 'like', "%{$term}%")
                  ->orWhere('description', 'like', "%{$term}%");
            });
        }

        return $query->get();
    }

    #[Computed]
    public function activeProject(): ?Project
    {
        if (! $this->selectedProjectId) {
            return null;
        }

        return Project::query()->with('tasks')->find($this->selectedProjectId);
    }

    #[Computed]
    public function filteredTasks()
    {
        if (! $this->activeProject) {
            return collect();
        }

        $tasks = $this->activeProject->tasks;
        $term = mb_strtolower(trim($this->taskSearch));

        return $tasks->filter(function (Task $task) use ($term) {
            $matchesText = $term === ''
                || str_contains(mb_strtolower($task->task_name), $term)
                || str_contains(mb_strtolower($task->task_description), $term)
                || str_contains(mb_strtolower('TSK-' . $task->id), $term);

            $matchesStatus = $this->taskStatusFilter === 'all'
                || $task->status === $this->taskStatusFilter;

            return $matchesText && $matchesStatus;
        })->values();
    }

    public function selectProject(int $projectId): void
    {
        $this->selectedProjectId = $projectId;
        $project = Project::find($projectId);
        if ($project) {
            $this->hourly_rate = (string) $project->hourly_rate;
            $this->project_status = (string) $project->status;
        }
        $this->resetValidation();
    }

    public function createProject(): void
    {
        $validated = $this->validate([
            'project_name' => ['required', 'string', 'max:255'],
            'client_name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'hourly_rate' => ['required', 'numeric', 'min:0'],
            'project_status' => ['required', 'string', 'max:100'],
        ]);

        $project = Project::create([
            'project_name' => $validated['project_name'],
            'client_name' => $validated['client_name'],
            'description' => $validated['description'],
            'hourly_rate' => $validated['hourly_rate'],
            'status' => $validated['project_status'],
        ]);

        $this->selectedProjectId = $project->id;
        $this->reset(['project_name', 'client_name', 'description']);
        $this->hourly_rate = (string) $project->hourly_rate;
        $this->project_status = (string) $project->status;

        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-modals');
    }

    public function editProject(int $projectId): void
    {
        $project = Project::find($projectId);
        if (! $project) {
            return;
        }

        $this->editingProjectId = $project->id;
        $this->edit_project_name = $project->project_name;
        $this->edit_client_name = $project->client_name;
        $this->edit_description = $project->description;
        $this->edit_hourly_rate = (string) $project->hourly_rate;
        $this->edit_project_status = (string) $project->status;

        $this->resetValidation();
        $this->dispatch('open-edit-project-modal');
    }

    public function updateProject(): void
    {
        if (! $this->editingProjectId) {
            return;
        }

        $validated = $this->validate([
            'edit_project_name' => ['required', 'string', 'max:255'],
            'edit_client_name' => ['required', 'string', 'max:255'],
            'edit_description' => ['required', 'string'],
            'edit_hourly_rate' => ['required', 'numeric', 'min:0'],
            'edit_project_status' => ['required', 'string', 'max:100'],
        ]);

        $project = Project::find($this->editingProjectId);
        if (! $project) {
            return;
        }

        $project->update([
            'project_name' => $validated['edit_project_name'],
            'client_name' => $validated['edit_client_name'],
            'description' => $validated['edit_description'],
            'hourly_rate' => $validated['edit_hourly_rate'],
            'status' => $validated['edit_project_status'],
        ]);

        if ($this->selectedProjectId === $project->id) {
            $this->hourly_rate = (string) $project->hourly_rate;
            $this->project_status = (string) $project->status;
        }

        $this->editingProjectId = null;
        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-modals');
    }

    public function updateHourlyRate(): void
    {
        if (! $this->activeProject) {
            return;
        }

        $validated = $this->validate([
            'hourly_rate' => ['required', 'numeric', 'min:0'],
            'project_status' => ['required', 'string', 'max:100'],
        ]);

        $this->activeProject->update([
            'hourly_rate' => $validated['hourly_rate'],
            'status' => $validated['project_status'],
        ]);

        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-drawers');
    }

    public function deleteProject(int $projectId): void
    {
        Project::whereKey($projectId)->delete();

        if ($this->selectedProjectId === $projectId) {
            $next = Project::query()->latest()->first();
            $this->selectedProjectId = $next?->id;
            if ($next) {
                $this->hourly_rate = (string) $next->hourly_rate;
                $this->project_status = (string) $next->status;
            }
        }

        unset($this->projects, $this->activeProject, $this->filteredTasks);
    }

    public function addTask(): void
    {
        if (! $this->activeProject) {
            return;
        }

        $validated = $this->validate([
            'task_name' => ['required', 'string', 'max:255'],
            'task_description' => ['required', 'string'],
            'estimated_hours' => ['required', 'numeric', 'min:0.1'],
            'task_status' => ['required', 'in:pending,in_progress,completed'],
        ]);

        Task::create([
            'project_id' => $this->activeProject->id,
            'task_name' => $validated['task_name'],
            'task_description' => $validated['task_description'],
            'estimated_hours' => $validated['estimated_hours'],
            'status' => $validated['task_status'],
        ]);

        $this->reset(['task_name', 'task_description']);
        $this->estimated_hours = '1.00';
        $this->task_status = 'pending';

        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-modals');
    }

    public function editTask(int $taskId): void
    {
        $task = Task::find($taskId);
        if (! $task) {
            return;
        }

        $this->editingTaskId = $task->id;
        $this->edit_task_name = $task->task_name;
        $this->edit_task_description = $task->task_description;
        $this->edit_estimated_hours = (string) $task->estimated_hours;
        $this->edit_task_status = (string) $task->status;

        $this->resetValidation();
        $this->dispatch('open-edit-task-modal');
    }

    public function updateTask(): void
    {
        if (! $this->editingTaskId) {
            return;
        }

        $validated = $this->validate([
            'edit_task_name' => ['required', 'string', 'max:255'],
            'edit_task_description' => ['required', 'string'],
            'edit_estimated_hours' => ['required', 'numeric', 'min:0.1'],
            'edit_task_status' => ['required', 'in:pending,in_progress,completed'],
        ]);

        $task = Task::find($this->editingTaskId);
        if (! $task) {
            return;
        }

        $task->update([
            'task_name' => $validated['edit_task_name'],
            'task_description' => $validated['edit_task_description'],
            'estimated_hours' => $validated['edit_estimated_hours'],
            'status' => $validated['edit_task_status'],
        ]);

        $this->editingTaskId = null;
        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-modals');
        $this->dispatch('close-drawers');
    }

    public function updateTaskStatus(int $taskId, string $status): void
    {
        if (! in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            return;
        }

        Task::whereKey($taskId)->update(['status' => $status]);
        unset($this->projects, $this->activeProject, $this->filteredTasks);
    }

    public function deleteTask(int $taskId): void
    {
        Task::whereKey($taskId)->delete();
        unset($this->projects, $this->activeProject, $this->filteredTasks);
        $this->dispatch('close-drawers');
    }
};
?>

<div
    x-data="{
        sidebarOpen: true,
        viewMode: 'board',

        projectModalOpen: false,
        editProjectModalOpen: false,
        taskModalOpen: false,
        editTaskModalOpen: false,

        projectSettingsDrawerOpen: false,
        taskDetailDrawerOpen: false,
        selectedTask: null,

        draggedTaskId: null,
        dragOverCol: null,

        openTaskModal(defaultStatus = 'pending') {
            $wire.set('task_status', defaultStatus);
            this.taskModalOpen = true;
        },

        openTaskDrawer(task) {
            this.selectedTask = task;
            this.taskDetailDrawerOpen = true;
        },

        handleDrop(targetStatus) {
            if (this.draggedTaskId) {
                $wire.updateTaskStatus(this.draggedTaskId, targetStatus);
            }
            this.draggedTaskId = null;
            this.dragOverCol = null;
        }
    }"
    x-on:open-edit-project-modal.window="editProjectModalOpen = true"
    x-on:open-edit-task-modal.window="editTaskModalOpen = true"
    x-on:close-modals.window="projectModalOpen = false; editProjectModalOpen = false; taskModalOpen = false; editTaskModalOpen = false"
    x-on:close-drawers.window="projectSettingsDrawerOpen = false; taskDetailDrawerOpen = false; selectedTask = null"
    x-on:keydown.escape.window="projectModalOpen = false; editProjectModalOpen = false; taskModalOpen = false; editTaskModalOpen = false; projectSettingsDrawerOpen = false; taskDetailDrawerOpen = false"
    class="min-h-screen bg-white text-[#172B4D] flex flex-col font-sans antialiased"
>
    {{-- TOP NAVBAR --}}
    <header class="h-14 border-b border-slate-200 bg-white px-4 flex items-center justify-between sticky top-0 z-30">
        <div class="flex items-center gap-3">
            <button type="button" @click="sidebarOpen = !sidebarOpen"
                    class="p-2 rounded hover:bg-slate-100 text-slate-600 cursor-pointer" title="Alternar barra lateral">
                <svg width="20" height="20" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>

            <div class="flex items-center gap-2.5 font-bold text-[#172B4D] text-base tracking-tight">
                <span class="w-7 h-7 rounded-md bg-[#0052CC] text-white flex items-center justify-center shrink-0 shadow-xs">
                    <svg width="16" height="16" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <rect x="4" y="4" width="7" height="7" rx="1.5"/>
                        <rect x="13" y="13" width="7" height="7" rx="1.5"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 8h7M16.5 4.5v7M4 17h7"/>
                    </svg>
                </span>
                <span>{{ config('app.name') }}</span>
            </div>

            {{-- Dropdown Projetos com Pesquisa --}}
            <div x-data="{ open: false }" class="relative ml-2">
                <button type="button" @click="open = !open" @click.outside="open = false"
                        class="flex items-center gap-1.5 px-2.5 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 rounded transition cursor-pointer">
                    <span>Projetos</span>
                    <svg width="14" height="14" class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <div x-show="open" x-transition
                     class="absolute left-0 mt-1.5 w-80 bg-white rounded-md shadow-lg border border-slate-200 py-2 z-50"
                     style="display: none;">
                    <div class="px-3 pb-2 border-b border-slate-100">
                        <input type="text" wire:model.live.debounce.250ms="projectSearch"
                               placeholder="Pesquisar projeto ou cliente..."
                               class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded focus:outline-none focus:border-[#0052CC]">
                    </div>
                    <div class="max-h-60 overflow-y-auto divide-y divide-slate-100 mt-1">
                        @forelse($this->projects as $project)
                            <div class="px-3 py-2 hover:bg-blue-50/70 flex items-center justify-between gap-2 {{ $selectedProjectId === $project->id ? 'bg-blue-50' : '' }}">
                                <button type="button"
                                        wire:click="selectProject({{ $project->id }})"
                                        @click="open = false"
                                        class="text-left flex-1 min-w-0 cursor-pointer">
                                    <p class="text-sm font-medium truncate {{ $selectedProjectId === $project->id ? 'text-[#0052CC]' : 'text-[#172B4D]' }}">
                                        {{ $project->project_name }}
                                    </p>
                                    <p class="text-xs text-slate-500 truncate">{{ $project->client_name }}</p>
                                </button>
                                <button type="button"
                                        wire:click="editProject({{ $project->id }})"
                                        @click="open = false"
                                        class="text-xs text-slate-500 hover:text-[#0052CC] px-1.5 py-0.5 rounded hover:bg-white cursor-pointer shrink-0">
                                    Editar
                                </button>
                            </div>
                        @empty
                            <p class="px-3 py-3 text-xs text-slate-500 text-center">Nenhum projeto encontrado.</p>
                        @endforelse
                    </div>
                    <div class="border-t border-slate-100 mt-1 pt-1.5 px-2">
                        <button type="button" @click="open = false; projectModalOpen = true"
                                class="w-full text-left px-2 py-1.5 text-xs font-semibold text-[#0052CC] hover:bg-blue-50 rounded cursor-pointer">
                            + Criar novo projeto
                        </button>
                    </div>
                </div>
            </div>

            {{-- Botão Criar --}}
            <div x-data="{ createDrop: false }" class="relative">
                <div class="inline-flex rounded">
                    <button type="button"
                            @click="{{ $this->activeProject ? 'openTaskModal(\'pending\')' : 'projectModalOpen = true' }}"
                            class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-3 py-1.5 rounded-l transition cursor-pointer">
                        Criar
                    </button>
                    <button type="button" @click="createDrop = !createDrop" @click.outside="createDrop = false"
                            class="bg-[#0052CC] hover:bg-[#0065FF] text-white px-2 py-1.5 rounded-r border-l border-blue-400/40 transition cursor-pointer">
                        <svg width="14" height="14" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                </div>

                <div x-show="createDrop" x-transition
                     class="absolute left-0 mt-1.5 w-52 bg-white rounded-md shadow-lg border border-slate-200 py-1 z-50"
                     style="display: none;">
                    <button type="button" @click="createDrop = false; projectModalOpen = true"
                            class="w-full text-left px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 flex items-center gap-2 cursor-pointer">
                        <span class="w-2 h-2 rounded-full bg-indigo-600 shrink-0"></span>
                        Novo Projeto
                    </button>
                    @if($this->activeProject)
                        <button type="button" @click="createDrop = false; openTaskModal('pending')"
                                class="w-full text-left px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 flex items-center gap-2 cursor-pointer">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                            Nova Tarefa no Projeto
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Pesquisa Global de Tarefas na Navbar --}}
        <div class="flex items-center gap-3">
            @if($this->activeProject)
                <div class="relative hidden md:block">
                    <input type="text"
                           wire:model.live.debounce.250ms="taskSearch"
                           placeholder="Buscar tarefas..."
                           class="px-3 py-1.5 text-sm border border-slate-300 rounded focus:outline-none focus:border-[#0052CC] w-56">
                </div>

                <button type="button" wire:click="editProject({{ $this->activeProject->id }})"
                        class="text-xs font-medium text-slate-700 hover:bg-slate-100 px-2.5 py-1.5 rounded border border-slate-200 cursor-pointer">
                    Editar Projeto
                </button>

                <button type="button" @click="projectSettingsDrawerOpen = true"
                        class="p-2 rounded hover:bg-slate-100 text-slate-600 cursor-pointer"
                        title="Configurações e Valor/Hora do Projeto">
                    <svg width="20" height="20" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </button>
            @endif
        </div>
    </header>

    {{-- CORPO PRINCIPAL --}}
    <div class="flex flex-1 overflow-hidden">
        {{-- SIDEBAR ESQUERDA --}}
        <aside x-show="sidebarOpen" x-transition
               class="w-64 bg-[#F4F5F7] border-r border-slate-200 flex flex-col justify-between shrink-0 overflow-y-auto">
            <div class="p-3 space-y-5">
                @if($this->activeProject)
                    @php $proj = $this->activeProject; @endphp
                    <div class="flex items-center gap-3 px-2 pt-1">
                        <div class="w-8 h-8 rounded bg-[#0052CC] text-white font-bold text-xs flex items-center justify-center shrink-0">
                            {{ strtoupper(substr($proj->project_name, 0, 2)) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-[#172B4D] truncate">{{ $proj->project_name }}</p>
                            <p class="text-xs text-slate-500 truncate">{{ $proj->client_name }}</p>
                        </div>
                        <button type="button" wire:click="editProject({{ $proj->id }})"
                                class="text-xs text-slate-500 hover:text-[#0052CC] p-1 rounded hover:bg-slate-200/70 cursor-pointer"
                                title="Editar projeto selecionado">
                            ✎
                        </button>
                    </div>

                    <div>
                        <p class="px-2 text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            Planejamento
                        </p>
                        <nav class="space-y-1">
                            <button type="button" @click="viewMode = 'board'"
                                    :class="viewMode === 'board' ? 'bg-[#E9F2FF] text-[#0052CC] font-semibold' : 'text-slate-700 hover:bg-slate-200/70'"
                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-sm rounded transition cursor-pointer">
                                <svg width="16" height="16" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
                                </svg>
                                <span>Quadro Kanban</span>
                            </button>

                            <button type="button" @click="viewMode = 'table'"
                                    :class="viewMode === 'table' ? 'bg-[#E9F2FF] text-[#0052CC] font-semibold' : 'text-slate-700 hover:bg-slate-200/70'"
                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-sm rounded transition cursor-pointer">
                                <svg width="16" height="16" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                                </svg>
                                <span>Lista & Orçamento</span>
                            </button>

                            <button type="button" @click="projectSettingsDrawerOpen = true"
                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:bg-slate-200/70 rounded transition cursor-pointer">
                                <svg width="16" height="16" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c1.11 0 2.08-.402 2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                <span>Ajustar Valor/Hora</span>
                            </button>
                        </nav>
                    </div>
                @endif

                {{-- SEÇÃO DE PROJETOS: PESQUISA + CRUD --}}
                <div class="pt-3 border-t border-slate-200 space-y-2.5">
                    <div class="flex items-center justify-between px-1">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            Projetos ({{ $this->projects->count() }})
                        </span>
                        <button type="button" @click="projectModalOpen = true"
                                class="text-xs font-bold text-[#0052CC] hover:underline cursor-pointer">
                            + Novo
                        </button>
                    </div>

                    <div class="relative px-0.5">
                        <input type="text"
                               wire:model.live.debounce.250ms="projectSearch"
                               placeholder="Pesquisar projeto..."
                               class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 text-xs text-[#172B4D] placeholder-slate-400 focus:outline-none focus:border-[#0052CC]">
                        @if($projectSearch !== '')
                            <button type="button" wire:click="$set('projectSearch', '')"
                                    class="absolute right-2 top-1.5 text-xs text-slate-400 hover:text-slate-600 cursor-pointer"
                                    title="Limpar pesquisa">
                                ✕
                            </button>
                        @endif
                    </div>

                    <div class="space-y-1.5">
                        @forelse($this->projects as $project)
                            @php $isSelected = $selectedProjectId === $project->id; @endphp
                            <div wire:key="sidebar-project-{{ $project->id }}"
                                 class="group rounded-md p-2.5 transition border {{ $isSelected ? 'bg-white border-blue-300 shadow-xs' : 'border-transparent hover:bg-slate-200/60' }}">
                                <div class="flex items-start justify-between gap-1.5">
                                    <button type="button" wire:click="selectProject({{ $project->id }})"
                                            class="text-left flex-1 min-w-0 cursor-pointer">
                                        <p class="text-xs font-semibold truncate {{ $isSelected ? 'text-[#0052CC]' : 'text-[#172B4D]' }}">
                                            {{ $project->project_name }}
                                        </p>
                                        <p class="text-[11px] text-slate-500 truncate">
                                            {{ $project->client_name }} · {{ ucfirst($project->status) }}
                                        </p>
                                    </button>

                                    <div class="flex items-center gap-1 shrink-0">
                                        <button type="button" wire:click="editProject({{ $project->id }})"
                                                class="text-slate-400 hover:text-[#0052CC] text-xs px-1 cursor-pointer"
                                                title="Editar projeto">
                                            ✎
                                        </button>
                                        <button type="button" wire:click="deleteProject({{ $project->id }})"
                                                wire:confirm="Excluir este projeto e todas as tarefas?"
                                                class="text-slate-400 hover:text-red-600 text-xs px-1 cursor-pointer"
                                                title="Excluir projeto">
                                            ✕
                                        </button>
                                    </div>
                                </div>
                                <div class="mt-2 pt-1.5 border-t border-slate-100 flex items-center justify-between text-[11px]">
                                    <span class="text-slate-500">{{ number_format($project->total_hours, 2, ',', '.') }}h</span>
                                    <span class="font-bold text-emerald-700">
                                        R$ {{ number_format($project->estimated_total, 2, ',', '.') }}
                                    </span>
                                </div>
                            </div>
                        @empty
                            <p class="px-2 py-2 text-xs text-slate-500">
                                {{ $projectSearch !== '' ? 'Nenhum projeto encontrado para "' . $projectSearch . '".' : 'Nenhum projeto cadastrado.' }}
                            </p>
                        @endforelse
                    </div>
                </div>
            </div>
        </aside>

        {{-- ÁREA DO QUADRO --}}
        <main class="flex-1 bg-white overflow-y-auto p-6">
            @if($this->activeProject)
                @php
                    $proj = $this->activeProject;
                    $visibleTasks = $this->filteredTasks;
                    $statusLabels = [
                        'draft' => ['label' => 'Rascunho', 'class' => 'bg-slate-100 text-slate-700'],
                        'proposal' => ['label' => 'Proposta', 'class' => 'bg-amber-100 text-amber-800'],
                        'active' => ['label' => 'Em andamento', 'class' => 'bg-blue-100 text-[#0052CC]'],
                        'completed' => ['label' => 'Concluído', 'class' => 'bg-emerald-100 text-emerald-800'],
                    ];
                    $badge = $statusLabels[$proj->status] ?? ['label' => ucfirst($proj->status), 'class' => 'bg-slate-100 text-slate-700'];
                @endphp

                <div class="mb-6">
                    <div class="text-xs text-slate-500 flex items-center gap-1.5 mb-1">
                        <span>Projetos</span>
                        <span>/</span>
                        <span>{{ $proj->client_name }}</span>
                        <span>/</span>
                        <span class="text-slate-700 font-medium">{{ $proj->project_name }}</span>
                    </div>

                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-3">
                                <h1 class="text-2xl font-bold text-[#172B4D]">{{ $proj->project_name }}</h1>
                                <span class="text-[11px] font-bold uppercase px-2 py-0.5 rounded {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                                <button type="button" wire:click="editProject({{ $proj->id }})"
                                        class="text-xs font-medium text-[#0052CC] hover:underline cursor-pointer">
                                    Editar
                                </button>
                            </div>
                            <p class="text-sm text-slate-500 mt-1">{{ $proj->description }}</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <button type="button" @click="projectSettingsDrawerOpen = true"
                                    class="text-left bg-[#F4F5F7] hover:bg-slate-200/70 border border-slate-200 rounded-md px-4 py-2.5 transition cursor-pointer">
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-500">Valor / Hora</span>
                                <span class="text-base font-bold text-[#172B4D]">
                                    R$ {{ number_format($proj->hourly_rate, 2, ',', '.') }}
                                </span>
                            </button>

                            <div class="bg-[#F4F5F7] border border-slate-200 rounded-md px-4 py-2.5">
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-500">Horas Estimadas</span>
                                <span class="text-base font-bold text-[#0052CC]">
                                    {{ number_format($proj->total_hours, 2, ',', '.') }} h
                                </span>
                            </div>

                            <div class="bg-emerald-50 border border-emerald-200 rounded-md px-4 py-2.5">
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">Orçamento Total</span>
                                <span class="text-base font-extrabold text-emerald-700">
                                    R$ {{ number_format($proj->estimated_total, 2, ',', '.') }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Barra de Pesquisa e Filtros de Tarefas --}}
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5 pb-3 border-b border-slate-100">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="relative">
                            <input type="text"
                                   wire:model.live.debounce.250ms="taskSearch"
                                   placeholder="Pesquisar tarefa ou código..."
                                   class="px-3 py-1.5 text-sm border border-slate-300 rounded focus:outline-none focus:border-[#0052CC] w-60">
                            @if($taskSearch !== '')
                                <button type="button" wire:click="$set('taskSearch', '')"
                                        class="absolute right-2.5 top-2 text-xs text-slate-400 hover:text-slate-600 cursor-pointer">
                                    ✕
                                </button>
                            @endif
                        </div>

                        <div x-data="{ open: false }" class="relative">
                            <button type="button" @click="open = !open" @click.outside="open = false"
                                    class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium rounded border border-slate-200 hover:bg-slate-100 text-slate-700 cursor-pointer"
                                    :class="{ 'bg-blue-50 text-[#0052CC] border-blue-200': @js($taskStatusFilter) !== 'all' }">
                                <span>
                                    Status:
                                    @if($taskStatusFilter === 'pending') Pendente
                                    @elseif($taskStatusFilter === 'in_progress') Em andamento
                                    @elseif($taskStatusFilter === 'completed') Concluída
                                    @else Todos
                                    @endif
                                </span>
                                <svg width="14" height="14" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <div x-show="open" x-transition
                                 class="absolute left-0 mt-1 w-44 bg-white rounded-md shadow-lg border border-slate-200 py-1 z-30"
                                 style="display: none;">
                                <button type="button" wire:click="$set('taskStatusFilter', 'all')" @click="open = false"
                                        class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-100 cursor-pointer">Todos</button>
                                <button type="button" wire:click="$set('taskStatusFilter', 'pending')" @click="open = false"
                                        class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-100 cursor-pointer">Pendente</button>
                                <button type="button" wire:click="$set('taskStatusFilter', 'in_progress')" @click="open = false"
                                        class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-100 cursor-pointer">Em andamento</button>
                                <button type="button" wire:click="$set('taskStatusFilter', 'completed')" @click="open = false"
                                        class="w-full text-left px-3 py-1.5 text-xs hover:bg-slate-100 cursor-pointer">Concluída</button>
                            </div>
                        </div>

                        @if($taskSearch !== '' || $taskStatusFilter !== 'all')
                            <button type="button"
                                    wire:click="$set('taskSearch', ''); $set('taskStatusFilter', 'all')"
                                    class="text-xs text-[#0052CC] hover:underline cursor-pointer">
                                Limpar filtros
                            </button>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" @click="openTaskModal('pending')"
                                class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-3.5 py-1.5 rounded transition cursor-pointer">
                            + Nova Tarefa
                        </button>

                        <button type="button" @click="projectSettingsDrawerOpen = true"
                                class="bg-[#F4F5F7] hover:bg-slate-200 text-slate-700 text-sm font-medium px-3 py-1.5 rounded transition cursor-pointer">
                            Ajustar R$/h
                        </button>
                    </div>
                </div>

                {{-- QUADRO KANBAN --}}
                <div x-show="viewMode === 'board'" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                    @php
                        $columns = [
                            'pending' => ['title' => 'PENDENTE', 'tagBg' => 'bg-slate-200 text-slate-700'],
                            'in_progress' => ['title' => 'EM ANDAMENTO', 'tagBg' => 'bg-blue-100 text-[#0052CC]'],
                            'completed' => ['title' => 'CONCLUÍDA', 'tagBg' => 'bg-emerald-100 text-emerald-800'],
                        ];
                    @endphp

                    @foreach($columns as $statusKey => $col)
                        @php
                            $colTasks = $visibleTasks->where('status', $statusKey);
                            $colHours = $colTasks->sum('estimated_hours');
                            $colTotal = (float) $colHours * (float) $proj->hourly_rate;
                        @endphp

                        <div
                            @dragover.prevent="dragOverCol = '{{ $statusKey }}'"
                            @dragleave="if (dragOverCol === '{{ $statusKey }}') dragOverCol = null"
                            @drop.prevent="handleDrop('{{ $statusKey }}')"
                            :class="dragOverCol === '{{ $statusKey }}' ? 'ring-2 ring-[#0052CC] bg-blue-50/50' : 'bg-[#F4F5F7]'"
                            class="rounded-md p-3 min-h-[420px] flex flex-col transition-all"
                        >
                            <div class="flex items-center justify-between px-1 py-1.5 mb-2.5 gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold uppercase tracking-wide text-slate-600">
                                        {{ $col['title'] }}
                                    </span>
                                    <span class="text-xs font-semibold bg-slate-200 text-slate-700 px-2 py-0.5 rounded-full">
                                        {{ $colTasks->count() }}
                                    </span>
                                </div>
                                <span class="text-[11px] font-semibold text-slate-500 whitespace-nowrap">
                                    {{ number_format($colHours, 1, ',', '.') }}h · R$ {{ number_format($colTotal, 2, ',', '.') }}
                                </span>
                            </div>

                            <div class="space-y-2.5 flex-1">
                                @forelse($colTasks as $task)
                                    @php
                                        $subtotal = (float) $task->estimated_hours * (float) $proj->hourly_rate;
                                        $taskPayload = [
                                            'id' => $task->id,
                                            'code' => 'TSK-' . $task->id,
                                            'task_name' => $task->task_name,
                                            'task_description' => $task->task_description,
                                            'estimated_hours' => number_format($task->estimated_hours, 2, ',', '.'),
                                            'subtotal' => number_format($subtotal, 2, ',', '.'),
                                            'status' => $task->status,
                                        ];
                                    @endphp

                                    <div
                                        wire:key="board-task-{{ $task->id }}"
                                        draggable="true"
                                        @dragstart="draggedTaskId = {{ $task->id }}"
                                        @dragend="draggedTaskId = null; dragOverCol = null"
                                        @click='openTaskDrawer(@json($taskPayload))'
                                        class="group bg-white rounded border border-slate-200 hover:border-blue-300 p-3.5 cursor-pointer transition select-none"
                                    >
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="text-sm font-semibold text-[#172B4D] group-hover:text-[#0052CC]">
                                                {{ $task->task_name }}
                                            </p>

                                            <div class="flex items-center gap-1 shrink-0" @click.stop>
                                                <button type="button" wire:click="editTask({{ $task->id }})"
                                                        class="opacity-0 group-hover:opacity-100 text-xs text-slate-400 hover:text-[#0052CC] px-1 rounded hover:bg-slate-100 transition cursor-pointer"
                                                        title="Editar tarefa">
                                                    ✎
                                                </button>
                                                <button type="button" wire:click="deleteTask({{ $task->id }})"
                                                        class="opacity-0 group-hover:opacity-100 text-xs text-slate-400 hover:text-red-600 px-1 rounded hover:bg-red-50 transition cursor-pointer"
                                                        title="Excluir tarefa">
                                                    ✕
                                                </button>
                                            </div>
                                        </div>

                                        <p class="text-xs text-slate-500 mt-1 line-clamp-2">{{ $task->task_description }}</p>

                                        <div class="mt-2.5 flex items-center gap-1.5">
                                            <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800">
                                                R$ {{ number_format($subtotal, 2, ',', '.') }}
                                            </span>
                                            <span class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded {{ $col['tagBg'] }}">
                                                {{ number_format($task->estimated_hours, 2, ',', '.') }} h
                                            </span>
                                        </div>

                                        <div class="mt-3 pt-2 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                            <span class="font-semibold">TSK-{{ $task->id }}</span>
                                            <span class="bg-slate-100 text-slate-700 font-semibold px-2 py-0.5 rounded-full text-[11px]">
                                                {{ number_format($task->estimated_hours, 1, ',', '.') }}h
                                            </span>
                                        </div>
                                    </div>
                                @empty
                                    <div class="border-2 border-dashed border-slate-300/70 rounded-md p-6 text-center text-xs text-slate-400">
                                        {{ $taskSearch !== '' ? 'Nenhuma tarefa correspondente' : 'Arraste uma tarefa para cá' }}
                                    </div>
                                @endforelse
                            </div>

                            <button type="button" @click="openTaskModal('{{ $statusKey }}')"
                                    class="mt-2.5 w-full text-left px-2.5 py-2 rounded text-xs font-semibold text-slate-600 hover:bg-slate-200/80 cursor-pointer">
                                + Adicionar tarefa
                            </button>
                        </div>
                    @endforeach
                </div>

                {{-- TABELA --}}
                <div x-show="viewMode === 'table'" style="display: none;"
                     class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#F4F5F7] border-b border-slate-200 text-xs font-bold text-slate-600 uppercase">
                                <th class="py-3 px-4">Código</th>
                                <th class="py-3 px-4">Tarefa</th>
                                <th class="py-3 px-4">Horas</th>
                                <th class="py-3 px-4">Subtotal</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            @forelse($visibleTasks as $task)
                                @php $subtotal = (float) $task->estimated_hours * (float) $proj->hourly_rate; @endphp
                                <tr wire:key="table-task-{{ $task->id }}" class="hover:bg-slate-50">
                                    <td class="py-3 px-4 font-mono text-xs text-slate-500">TSK-{{ $task->id }}</td>
                                    <td class="py-3 px-4">
                                        <p class="font-medium text-[#172B4D]">{{ $task->task_name }}</p>
                                        <p class="text-xs text-slate-500">{{ $task->task_description }}</p>
                                    </td>
                                    <td class="py-3 px-4 whitespace-nowrap">{{ number_format($task->estimated_hours, 2, ',', '.') }} h</td>
                                    <td class="py-3 px-4 whitespace-nowrap font-semibold text-emerald-700">R$ {{ number_format($subtotal, 2, ',', '.') }}</td>
                                    <td class="py-3 px-4 whitespace-nowrap">
                                        <select wire:change="updateTaskStatus({{ $task->id }}, $event.target.value)"
                                                class="rounded border-slate-300 border px-2 py-1 text-xs bg-white">
                                            <option value="pending" @selected($task->status === 'pending')>Pendente</option>
                                            <option value="in_progress" @selected($task->status === 'in_progress')>Em andamento</option>
                                            <option value="completed" @selected($task->status === 'completed')>Concluída</option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap space-x-2">
                                        <button type="button" wire:click="editTask({{ $task->id }})"
                                                class="text-xs font-medium text-[#0052CC] hover:underline cursor-pointer">Editar</button>
                                        <button type="button" wire:click="deleteTask({{ $task->id }})"
                                                class="text-xs text-red-600 hover:underline cursor-pointer">Remover</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-8 text-center text-slate-500">Nenhuma tarefa encontrada.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="max-w-md mx-auto mt-16 text-center bg-[#F4F5F7] border border-slate-200 rounded-lg p-8">
                    <h2 class="text-lg font-bold text-[#172B4D]">Nenhum projeto selecionado</h2>
                    <p class="text-sm text-slate-500 mt-1 mb-5">Crie um novo projeto para começar.</p>
                    <button type="button" @click="projectModalOpen = true"
                            class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">
                        Criar Projeto
                    </button>
                </div>
            @endif
        </main>
    </div>

    {{-- MODAL NOVO PROJETO --}}
    <div x-show="projectModalOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4" style="display: none;">
        <div @click.outside="projectModalOpen = false" class="bg-white rounded-lg shadow-xl border border-slate-200 w-full max-w-lg">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-bold text-[#172B4D]">Novo Projeto</h2>
                <button type="button" @click="projectModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form wire:submit="createProject" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nome do Projeto</label>
                    <input type="text" wire:model="project_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('project_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Cliente</label>
                    <input type="text" wire:model="client_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('client_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Valor/Hora (R$)</label>
                        <input type="number" step="0.01" min="0" wire:model="hourly_rate" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                        @error('hourly_rate') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Status</label>
                        <select wire:model="project_status" class="w-full rounded border-slate-300 border px-3 py-2 text-sm bg-white">
                            <option value="draft">Rascunho</option>
                            <option value="proposal">Proposta</option>
                            <option value="active">Em andamento</option>
                            <option value="completed">Concluído</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Descrição</label>
                    <textarea rows="3" wire:model="description" class="w-full rounded border-slate-300 border px-3 py-2 text-sm"></textarea>
                    @error('description') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="projectModalOpen = false" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded cursor-pointer">Cancelar</button>
                    <button type="submit" class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">Criar Projeto</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL EDITAR PROJETO --}}
    <div x-show="editProjectModalOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4" style="display: none;">
        <div @click.outside="editProjectModalOpen = false" class="bg-white rounded-lg shadow-xl border border-slate-200 w-full max-w-lg">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-bold text-[#172B4D]">Editar Projeto</h2>
                <button type="button" @click="editProjectModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form wire:submit="updateProject" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Nome do Projeto</label>
                    <input type="text" wire:model="edit_project_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('edit_project_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Cliente</label>
                    <input type="text" wire:model="edit_client_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('edit_client_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Valor/Hora (R$)</label>
                        <input type="number" step="0.01" min="0" wire:model="edit_hourly_rate" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                        @error('edit_hourly_rate') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Status</label>
                        <select wire:model="edit_project_status" class="w-full rounded border-slate-300 border px-3 py-2 text-sm bg-white">
                            <option value="draft">Rascunho</option>
                            <option value="proposal">Proposta</option>
                            <option value="active">Em andamento</option>
                            <option value="completed">Concluído</option>
                        </select>
                        @error('edit_project_status') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Descrição</label>
                    <textarea rows="3" wire:model="edit_description" class="w-full rounded border-slate-300 border px-3 py-2 text-sm"></textarea>
                    @error('edit_description') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="editProjectModalOpen = false" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded cursor-pointer">Cancelar</button>
                    <button type="submit" class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL NOVA TAREFA --}}
    <div x-show="taskModalOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4" style="display: none;">
        <div @click.outside="taskModalOpen = false" class="bg-white rounded-lg shadow-xl border border-slate-200 w-full max-w-lg">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-bold text-[#172B4D]">Nova Tarefa</h2>
                <button type="button" @click="taskModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form wire:submit="addTask" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Tarefa</label>
                    <input type="text" wire:model="task_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('task_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Descrição</label>
                    <textarea rows="3" wire:model="task_description" class="w-full rounded border-slate-300 border px-3 py-2 text-sm"></textarea>
                    @error('task_description') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Horas</label>
                        <input type="number" step="0.1" min="0.1" wire:model="estimated_hours" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                        @error('estimated_hours') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Status</label>
                        <select wire:model="task_status" class="w-full rounded border-slate-300 border px-3 py-2 text-sm bg-white">
                            <option value="pending">Pendente</option>
                            <option value="in_progress">Em andamento</option>
                            <option value="completed">Concluída</option>
                        </select>
                    </div>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="taskModalOpen = false" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded cursor-pointer">Cancelar</button>
                    <button type="submit" class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">+ Tarefa</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL EDITAR TAREFA --}}
    <div x-show="editTaskModalOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/50 z-50 flex items-center justify-center p-4" style="display: none;">
        <div @click.outside="editTaskModalOpen = false" class="bg-white rounded-lg shadow-xl border border-slate-200 w-full max-w-lg">
            <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-base font-bold text-[#172B4D]">Editar Tarefa</h2>
                <button type="button" @click="editTaskModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form wire:submit="updateTask" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Tarefa</label>
                    <input type="text" wire:model="edit_task_name" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                    @error('edit_task_name') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Descrição</label>
                    <textarea rows="3" wire:model="edit_task_description" class="w-full rounded border-slate-300 border px-3 py-2 text-sm"></textarea>
                    @error('edit_task_description') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Horas</label>
                        <input type="number" step="0.1" min="0.1" wire:model="edit_estimated_hours" class="w-full rounded border-slate-300 border px-3 py-2 text-sm">
                        @error('edit_estimated_hours') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Status</label>
                        <select wire:model="edit_task_status" class="w-full rounded border-slate-300 border px-3 py-2 text-sm bg-white">
                            <option value="pending">Pendente</option>
                            <option value="in_progress">Em andamento</option>
                            <option value="completed">Concluída</option>
                        </select>
                        @error('edit_task_status') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="editTaskModalOpen = false" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded cursor-pointer">Cancelar</button>
                    <button type="submit" class="bg-[#0052CC] hover:bg-[#0065FF] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">Salvar Tarefa</button>
                </div>
            </form>
        </div>
    </div>

    {{-- DRAWER CONFIGURAÇÕES DO PROJETO --}}
    <div x-show="projectSettingsDrawerOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/40 z-50 flex justify-end" style="display: none;">
        <div @click.outside="projectSettingsDrawerOpen = false" class="w-full max-w-md bg-white h-full shadow-2xl border-l border-slate-200 p-6 overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-5">
                <h3 class="text-base font-bold text-[#172B4D]">Configurações do Projeto</h3>
                <button type="button" @click="projectSettingsDrawerOpen = false" class="text-slate-500 hover:text-slate-700 cursor-pointer">✕</button>
            </div>
            @if($this->activeProject)
                <form wire:submit="updateHourlyRate" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Valor/Hora (R$)</label>
                        <input type="number" step="0.01" min="0" wire:model="hourly_rate" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Status</label>
                        <select wire:model="project_status" class="w-full rounded border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="draft">Rascunho</option>
                            <option value="proposal">Proposta</option>
                            <option value="active">Em andamento</option>
                            <option value="completed">Concluído</option>
                        </select>
                    </div>
                    <div class="flex items-center justify-between pt-3">
                        <button type="button"
                                wire:click="editProject({{ $this->activeProject->id }})"
                                @click="projectSettingsDrawerOpen = false"
                                class="text-xs font-semibold text-[#0052CC] hover:underline cursor-pointer">
                            Editar todos os campos
                        </button>
                        <div class="flex gap-2">
                            <button type="button" @click="projectSettingsDrawerOpen = false" class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded cursor-pointer">Fechar</button>
                            <button type="submit" class="bg-[#0052CC] text-white text-sm font-medium px-4 py-2 rounded cursor-pointer">Salvar</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </div>

    {{-- DRAWER DETALHES DA TAREFA --}}
    <div x-show="taskDetailDrawerOpen" x-transition.opacity
         class="fixed inset-0 bg-slate-900/40 z-50 flex justify-end" style="display: none;">
        <div @click.outside="taskDetailDrawerOpen = false" class="w-full max-w-md bg-white h-full shadow-2xl border-l border-slate-200 p-6 overflow-y-auto">
            <template x-if="selectedTask">
                <div class="space-y-5">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                        <span class="text-xs font-bold text-[#0052CC] bg-blue-50 px-2.5 py-1 rounded" x-text="selectedTask.code"></span>
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    @click="$wire.editTask(selectedTask.id); taskDetailDrawerOpen = false"
                                    class="text-xs font-semibold text-[#0052CC] hover:bg-blue-50 px-2.5 py-1 rounded cursor-pointer">
                                Editar
                            </button>
                            <button type="button" @click="taskDetailDrawerOpen = false" class="text-slate-500 hover:text-slate-700 cursor-pointer">✕</button>
                        </div>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-[#172B4D]" x-text="selectedTask.task_name"></h3>
                        <p class="text-sm text-slate-600 mt-1" x-text="selectedTask.task_description"></p>
                    </div>
                    <div class="grid grid-cols-2 gap-3 bg-[#F4F5F7] p-4 rounded-md border border-slate-200">
                        <div>
                            <span class="block text-[11px] font-bold uppercase text-slate-500">Horas</span>
                            <span class="text-base font-bold text-[#172B4D]" x-text="selectedTask.estimated_hours + ' h'"></span>
                        </div>
                        <div>
                            <span class="block text-[11px] font-bold uppercase text-slate-500">Subtotal</span>
                            <span class="text-base font-bold text-emerald-700" x-text="'R$ ' + selectedTask.subtotal"></span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Status</label>
                        <select x-model="selectedTask.status"
                                @change="$wire.updateTaskStatus(selectedTask.id, selectedTask.status)"
                                class="w-full rounded border border-slate-300 px-3 py-2 text-sm bg-white">
                            <option value="pending">Pendente</option>
                            <option value="in_progress">Em andamento</option>
                            <option value="completed">Concluída</option>
                        </select>
                    </div>
                    <div class="pt-4 border-t border-slate-200 flex justify-between">
                        <button type="button" @click="$wire.deleteTask(selectedTask.id)"
                                class="text-xs font-semibold text-red-600 hover:bg-red-50 px-3 py-2 rounded cursor-pointer">
                            Remover tarefa
                        </button>
                        <button type="button" @click="taskDetailDrawerOpen = false"
                                class="bg-slate-800 text-white text-xs font-medium px-4 py-2 rounded cursor-pointer">
                            Concluído
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>