<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class FellowshipSeeder extends Seeder
{
    /**
     * Seeds 5 people manually
     *
     * @return void 
     */
    public function run(): void
    {
        DB::transaction(function () {
            $characters = [
                'frodo' => [
                    'name' => 'Frodo Baggins',
                    'email' => 'frodo@example.com',
                    'bio' => 'Small reach, big ambitions. Training for them Mordor stairs.',
                    'climbing_grade' => 'V3',
                    'climbing_since' => '2024-03-25',
                ],
                'sam' => [
                    'name' => 'Samwise Gamgee',
                    'email' => 'sam@example.com',
                    'bio' => 'Reliable belayer. Always brings snacks for second breakfast.',
                    'climbing_grade' => 'V3',
                    'climbing_since' => '2024-04-06',
                ],
                'aragorn' => [
                    'name' => 'Aragorn',
                    'email' => 'aragorn@example.com',
                    'bio' => 'Ranger, outdoor climber, and fan of very long approaches.',
                    'climbing_grade' => 'V6',
                    'climbing_since' => '2015-06-01',
                ],
                'legolas' => [
                    'name' => 'Legolas',
                    'email' => 'legolas@example.com',
                    'bio' => 'Slab enthusiast. Working on making every move look effortless.',
                    'climbing_grade' => 'V8',
                    'climbing_since' => '2010-05-01',
                ],
                'gimli' => [
                    'name' => 'Gimli',
                    'email' => 'gimli@example.com',
                    'bio' => 'Dwarves are good sprinters.. Not climbers!',
                    'climbing_grade' => 'V1',
                    'climbing_since' => '2018-09-22',
                ],
            ];

            $users = [];
            $password = Hash::make('password');

            foreach ($characters as $key => $character) {
                $user = User::firstOrCreate(
                    ['email' => $character['email']],
                    [
                        'name' => $character['name'],
                        'password' => $password,
                        'email_verified_at' => now(),
                    ],
                );

                $users[$key] = $user;

                
                if (! DB::table('profiles')->where('user_id', $user->id)->exists()) {
                    DB::table('profiles')->insert([
                        'user_id' => $user->id,
                        'bio' => $character['bio'],
                        'profile_picture_path' => null,
                        'climbing_grade' => $character['climbing_grade'],
                        'climbing_since' => $character['climbing_since'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $postBodies = [
                'frodo' => 'Sent my first V3 today! The final mantle felt like climbing Mount Doom.',
                'sam' => 'Belaying Frodo this weekend. Anyone bringing snacks to the crag?',
                'aragorn' => 'Found a great outdoor boulder near Rivendell. Who wants to join the approach?',
                'legolas' => 'Working on quiet feet on the slab. Balance beats pulling harder.',
                'gimli' => 'Finally sent the steep V5! Now someone please explain slab climbing to me.',
            ];

            $posts = [];

            foreach ($postBodies as $author => $body) {
                $posts[$author] = Post::firstOrCreate([
                    'user_id' => $users[$author]->id,
                    'body' => $body,
                ]);
            }

            // Author key chooses user id, post key cheeses post id.
            $comments = [
                ['author' => 'sam', 'post' => 'frodo', 'body' => 'Proud of you, Mr Frodo! Your footwork looked much better.'],
                ['author' => 'frodo', 'post' => 'sam', 'body' => 'I will bring the lembas. Thanks for the catch!'],
                ['author' => 'gimli', 'post' => 'legolas', 'body' => 'Easy for an elf to say. Show me that foot placement next session.'],
                ['author' => 'frodo', 'post' => 'aragorn', 'body' => 'Count me in, as long as the approach is shorter than the walk to Mordor.'],
                ['author' => 'sam', 'post' => 'legolas', 'body' => 'Tried this today and it helped on the blue V3. Thank you!'],
            ];

            foreach ($comments as $comment) {
                Comment::firstOrCreate([
                    'user_id' => $users[$comment['author']]->id,
                    'post_id' => $posts[$comment['post']]->id,
                    'body' => $comment['body'],
                ]);
            }

            // Frodo likes two posts
            $likes = [
                ['user' => 'sam', 'post' => 'frodo'],
                ['user' => 'aragorn', 'post' => 'frodo'],
                ['user' => 'frodo', 'post' => 'aragorn'],
                ['user' => 'frodo', 'post' => 'legolas'],
                ['user' => 'gimli', 'post' => 'legolas'],
            ];

            foreach ($likes as $like) {
                Like::firstOrCreate([
                    'user_id' => $users[$like['user']]->id,
                    'post_id' => $posts[$like['post']]->id,
                ]);
            }
        });
    }
}
