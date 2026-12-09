<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Support;

use Plugins\SchoolAiPlanner\Application\Contracts\TeachingCatalogue;
use Plugins\SchoolAiPlanner\Application\Records\CatalogueSubject;

/**
 * An in-memory catalogue. It answers the way the legacy tables do, so the
 * scoping rules (class-pinned, teacher-pinned, loose fallback) are exercised.
 */
final class FakeTeachingCatalogue implements TeachingCatalogue
{
    /** @var array<string, string> teacherId => teacher_level ('' = none recorded) */
    public array $levels = [];
    /** @var array<string, list<string>> teacherId => class labels */
    public array $classes = [];
    /** @var list<array{id:int, name:string, class:string, teacher:list<string>, groupId:int, groupName:string, groupSub:?string}> */
    public array $subjects = [];

    /** @var list<string> every call, for "no call happened" assertions */
    public array $calls = [];

    public function teacher(string $id, string $level, array $classes = []): self
    {
        $this->levels[$id] = $level;
        $this->classes[$id] = $classes;
        return $this;
    }

    public function addSubject(int $id, string $name, string $class, array $teachers = [], int $groupId = 1, string $groupName = 'MATHÉMATIQUES', ?string $groupSub = null): self
    {
        $this->subjects[] = [
            'id' => $id, 'name' => $name, 'class' => $class, 'teacher' => $teachers,
            'groupId' => $groupId, 'groupName' => $groupName, 'groupSub' => $groupSub,
        ];
        return $this;
    }

    public function teacherLevel(string $teacherId): ?string
    {
        $this->calls[] = 'teacherLevel';
        return array_key_exists($teacherId, $this->levels) ? $this->levels[$teacherId] : null;
    }

    public function mayTeachClass(string $teacherId, string $classLabel): bool
    {
        $this->calls[] = 'mayTeachClass';
        return in_array($classLabel, $this->classes[$teacherId] ?? [], true);
    }

    public function subject(int $subjectId, string $classLabel, ?string $teacherId): ?CatalogueSubject
    {
        $this->calls[] = 'subject';
        foreach ($this->subjects as $s) {
            if ($s['id'] !== $subjectId || $s['class'] !== $classLabel) {
                continue;
            }
            if ($teacherId !== null && !in_array($teacherId, $s['teacher'], true)) {
                continue;
            }
            return $this->row($s);
        }
        return null;
    }

    public function subjectsOfClass(string $classLabel, ?string $teacherId): array
    {
        $this->calls[] = 'subjectsOfClass';
        $out = [];
        foreach ($this->subjects as $s) {
            if ($s['class'] !== $classLabel) {
                continue;
            }
            if ($teacherId !== null && !in_array($teacherId, $s['teacher'], true)) {
                continue;
            }
            $out[] = $this->row($s);
        }
        return $out;
    }

    /** @param array{id:int, name:string, class:string, teacher:list<string>, groupId:int, groupName:string, groupSub:?string} $s */
    private function row(array $s): CatalogueSubject
    {
        return new CatalogueSubject($s['id'], $s['name'], $s['groupId'], $s['groupName'], $s['groupSub']);
    }
}
