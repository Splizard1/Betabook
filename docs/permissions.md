# Betabook roles and permissions

Betabook has three account roles. New accounts start as `climber`. Email verification controls access to social actions and gym management for all three roles.

## Account roles

| Permission with a verified email | `climber` | `moderator` | `admin` |
| --- | --- | --- | --- |
| Publish posts and comments, like posts, and follow members or gyms | Yes | Yes | Yes |
| Edit or delete your own posts and comments, including editing post attachments | Yes | Yes | Yes |
| Delete another member's posts or comments | No | Yes | Yes |
| Edit another member's posts or comments | No | No | No |
| Propose a new gym or request ownership of an existing gym | Yes | Yes | Yes |
| View your own gym requests and transfers addressed to you | Yes | Yes | Yes |
| View the staff gym request queue and approve or reject requests | No | Yes | Yes |
| Edit gym details and create, edit, retire, or reactivate climbs | At gyms you own | At gyms you own | At any gym |
| Request a transfer of your gym ownership | At gyms you own | At gyms you own | At gyms you own |

Removing likes and unfollowing members or gyms also require a verified email.

## Public and signed-in access

- **Guests** can browse published gym and climb listings, member profiles, posts, and comments. They can also register, sign in, or request a password reset.
- **Any signed-in member** can view their personalised feed and follow status, edit their own account and profile, change their password, and delete their own account. Changing an email address requires the current password and resets email verification. Account deletion also requires the current password.
- **Private climb logs** can be created, viewed, edited, and deleted by the member who owns them. This applies to all roles, including staff, and works before email verification.

## Gym ownership and review

- Ownership is granted per gym. Multiple people can own the same gym, with the same permissions to update its details and manage its climbs.
- A new gym proposal stays private until approval publishes the gym and grants ownership to the requester. An approved ownership request adds the requester as a co-owner.
- A transfer starts with a current owner choosing a verified recipient. Approval transfers that owner's membership to the recipient and preserves the other owners' memberships.
- The review queue opens on pending requests. Staff can filter it to see approved or rejected requests. The staff review permission also covers requests they submit themselves.

## Code references

- Role defaults and seed data. [Default role migration](../database/migrations/2026_11_08_120001_add_role_id_to_users_table.php) · [Role seeder](../database/seeders/RoleSeeder.php)
- Login and verification requirements. [API routes](../routes/api.php) · [Authentication routes](../routes/auth.php)
- Content and private logs. [Post policy](../app/Policies/PostPolicy.php) · [Comment policy](../app/Policies/CommentPolicy.php) · [Climb log policy](../app/Policies/AscentPolicy.php)
- Gym ownership and review. [Gym policy](../app/Policies/GymPolicy.php) · [Climb policy](../app/Policies/ClimbPolicy.php) · [Gym request policy](../app/Policies/GymRequestPolicy.php) · [Gym request controller](../app/Http/Controllers/GymRequestController.php) · [Approval service](../app/Services/ReviewGymRequest.php)
