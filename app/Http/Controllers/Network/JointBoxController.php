<?php

namespace App\Http\Controllers\Network;

use App\Http\Controllers\Controller;
use App\Http\Requests\Network\StoreJointBoxRequest;
use App\Http\Requests\Network\UpdateJointBoxRequest;
use App\Models\JointBox;
use Illuminate\Http\JsonResponse;

/**
 * Joint boxes on the feeder cable into an ODC, managed from the topology page.
 */
class JointBoxController extends Controller
{
    public function store(StoreJointBoxRequest $request): JsonResponse
    {
        $jointBox = JointBox::create([...$request->validated(), 'updated_by' => $request->user()->id]);

        return response()->json(['success' => true, 'joint_box' => $jointBox], 201);
    }

    public function update(UpdateJointBoxRequest $request, JointBox $jointBox): JsonResponse
    {
        $jointBox->update([...$request->validated(), 'updated_by' => $request->user()->id]);

        return response()->json(['success' => true, 'joint_box' => $jointBox]);
    }

    public function destroy(JointBox $jointBox): JsonResponse
    {
        $jointBox->delete();

        return response()->json(['success' => true]);
    }
}
