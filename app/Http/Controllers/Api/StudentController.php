<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class StudentController extends Controller
{
    /**
     * GET /api/students
     * Paginated list of students with optional search & per_page (capped at 50).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Student::query();

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('course', 'like', "%{$search}%")
                    ->orWhere('student_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);
        $students = $query->latest()->paginate($perPage);

        return StudentResource::collection($students);
    }

    /**
     * POST /api/students
     * Create a new student record (HTTP 201).
     */
    public function store(StudentRequest $request): JsonResponse
    {
        $student = Student::create($request->validated());

        return (new StudentResource($student))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/students/{student}
     * Return a single student record (HTTP 200).
     */
    public function show(Student $student): StudentResource
    {
        return new StudentResource($student);
    }

    /**
     * PUT/PATCH /api/students/{student}
     * Update an existing student record (HTTP 200).
     */
    public function update(StudentRequest $request, Student $student): StudentResource
    {
        $student->update($request->validated());

        return new StudentResource($student->fresh());
    }

    /**
     * DELETE /api/students/{student}
     * Delete a student record (HTTP 204).
     */
    public function destroy(Student $student): Response
    {
        $student->delete();

        return response()->noContent();
    }
}
