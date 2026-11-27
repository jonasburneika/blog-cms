<?php

namespace BlogCms\Http\Controllers\Admin;

use BlogCms\Support\BlogModels;
use BlogCms\Http\Controllers\Controller;
use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPost;
use BlogCms\Models\GuestBlogRequest;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        $totalPosts = BlogModels::post()::count();
        $publishedPosts = BlogModels::post()::where('status', BlogPost::STATUS_PUBLISHED)->count();
        $totalCategories = BlogModels::category()::count();
        $pendingRequests = GuestBlogRequest::where('status', 'pending')->count();

        $recentPosts = BlogModels::post()::with('category')->latest()->take(5)->get();
        $recentGuestRequests = GuestBlogRequest::latest()->take(5)->get();

        return view('blog::admin.dashboard', compact(
            'user',
            'totalPosts',
            'publishedPosts',
            'totalCategories',
            'pendingRequests',
            'recentPosts',
            'recentGuestRequests',
        ));
    }
}
