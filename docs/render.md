# Deploy TaskFlow on Render

TaskFlow's Docker image runs PHP and Apache with `public/` as the document root. Render terminates HTTPS. The app reads its Supabase configuration from Render's environment variables.

1. Open the [Render deployment page](https://render.com/deploy?repo=https://github.com/anasessam-CS/TaskFlow) and sign in. Authorize access to the GitHub repository when prompted.
2. Review the Blueprint. It creates one web service on the **Free** instance plan.
3. Fill in `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY` with the Project URL and Publishable key from the existing TaskFlow Supabase project.
4. Select **Deploy** and wait for the service to become live. Open the HTTPS service URL shown by Render.
5. In Supabase, under **Authentication → URL Configuration**, set **Site URL** to the new HTTPS URL. Confirm that an existing account can sign in and view its tasks. To verify signup, register with a test address, follow the confirmation email, and sign in.

The service uses the existing Supabase database and SMTP configuration. If the admin and search migrations are already applied, the deployment uses them directly. Free services sleep after periods of inactivity, and the next request may take about a minute. Local PHP login sessions can expire when the instance restarts. User accounts and tasks remain in Supabase.
