-- =====================================================================
-- EduStack — seed data
-- Run AFTER database/schema.sql:  mysql -u root < database/seed.sql
--
-- Course URLs: the 18 verified URLs from PLAN.md §2.2 (courses 1-18),
--         plus 4 free beginner backend courses (courses 19-22).
-- Prices: PLN, checked against provider offers on 7 December 2026; 0.00 = free
--   Udemy:       current price on the Polish storefront (promotional that day).
--   Pluralsight: Core Tech plan, USD 30 per month (no single-course sales).
--   Coursera:    paid = USD 49 per month, the lowest published course price.
--   USD converted at NBP table 237/A/NBP/2026: 1 USD = 4.0919 PLN.
--   Ratings/durations are realistic approximations.
-- Descriptions are original summaries written for EduStack.
-- =====================================================================

USE edustack;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Platforms
-- ---------------------------------------------------------------------
INSERT INTO platforms (id, name, website_url) VALUES
    (1, 'Coursera',    'https://www.coursera.org'),
    (2, 'Udemy',       'https://www.udemy.com'),
    (3, 'Pluralsight', 'https://www.pluralsight.com');

-- ---------------------------------------------------------------------
-- Technologies (IDs are passed to Gemini in the AI system prompt)
-- ---------------------------------------------------------------------
INSERT INTO technologies (id, name) VALUES
    (1,  'PHP'),
    (2,  'MySQL'),
    (3,  'JavaScript'),
    (4,  'TypeScript'),
    (5,  'Python'),
    (6,  'HTML/CSS'),
    (7,  'React'),
    (8,  'Angular'),
    (9,  'Node.js'),
    (10, 'Docker'),
    (11, 'Git'),
    (12, 'SQL');

-- ---------------------------------------------------------------------
-- Courses (22) — created_at staggered so "newest" sorting is observable
-- ---------------------------------------------------------------------
INSERT INTO courses (id, title, platform_id, url, price, rating, duration, level, description, created_at) VALUES
(1, 'HTML, CSS, and Javascript for Web Developers', 1,
 'https://www.coursera.org/learn/html-css-javascript-for-web-developers',
 0.00, 4.7, '40h', 'Beginner',
 'A hands-on introduction to building modern web pages from scratch, starting with semantic HTML structure and CSS styling. You progress to responsive layouts that adapt to phones and desktops, then add interactivity with JavaScript and AJAX calls to a backend. The course closes with a complete, deployable single-page website built step by step.',
 '2025-01-10 09:00:00'),

(2, 'Web Development with Python', 1,
 'https://www.coursera.org/learn/microsoft-web-development-with-python',
 200.50, 4.4, '18h', 'Intermediate',
 'Shows how to use Python on the server side to build dynamic web applications backed by HTML and CSS templates. Topics include routing, handling forms, rendering templates and structuring a maintainable project. Learners finish by assembling a small working web app that ties the Python backend to a styled frontend.',
 '2025-02-03 09:00:00'),

(3, 'Programming Foundations with JavaScript, HTML and CSS', 1,
 'https://www.coursera.org/learn/duke-programming-web',
 0.00, 4.6, '26h', 'Beginner',
 'A first programming course that teaches core concepts such as variables, loops, conditionals and functions through visual, web-based projects. Learners manipulate images with JavaScript and publish interactive pages built with HTML and CSS. Ideal for complete beginners who want a gentle but rigorous start in programming.',
 '2025-02-20 09:00:00'),

(4, 'Web Programming with CSS, JavaScript and HTML', 1,
 'https://www.coursera.org/learn/bits-web-programming-with-css-javascript-html',
 200.50, 4.3, '15h', 'Beginner',
 'Covers the three pillars of client-side web programming with an emphasis on clean structure and maintainable styling. Learners practise DOM manipulation, event handling and form validation in JavaScript. Short graded exercises reinforce each concept on the way to a small multi-page project.',
 '2025-03-14 09:00:00'),

(5, 'Introduction to Web Development', 1,
 'https://www.coursera.org/learn/introduction-to-web-development',
 0.00, 4.6, '25h', 'Beginner',
 'Explains how the web works, from browsers and servers to HTTP requests, before diving into practical page building. Learners write HTML for content, CSS for presentation and simple JavaScript for behaviour. By the end, students can plan, build and publish their own personal website.',
 '2025-04-02 09:00:00'),

(6, 'Web Development Fundamentals: HTML, CSS & JavaScript', 1,
 'https://www.coursera.org/learn/web-development-fundamentals-html-css-javascript',
 0.00, 4.4, '12h', 'Beginner',
 'A compact, project-oriented overview of front-end fundamentals for people who want results quickly. It walks through page structure, Flexbox-based layouts and basic interactivity with JavaScript. Each module ends with a practical mini-project that builds confidence for further study.',
 '2025-04-25 09:00:00'),

(7, 'The Complete JavaScript Course: From Zero to Expert!', 2,
 'https://www.udemy.com/course/the-complete-javascript-course/',
 79.99, 4.7, '69h', 'Intermediate',
 'An in-depth JavaScript programme that moves from language basics to advanced topics such as closures, prototypal inheritance, asynchronous code, promises and modules. Theory lectures are paired with several real-world projects that train architecture and clean-code habits. Suited to learners who want a deep, professional-level understanding of modern JavaScript.',
 '2025-05-12 09:00:00'),

(8, '100 Days of Code: The Complete Python Pro Bootcamp', 2,
 'https://www.udemy.com/course/100-days-of-code/',
 79.99, 4.7, '56h', 'Beginner',
 'A daily-challenge bootcamp in which learners build one Python project per day for 100 days. It spans scripting, games, automation, data analysis, web scraping and web development, plus version control with Git. The steady routine turns beginners into confident, portfolio-ready Python developers.',
 '2025-06-01 09:00:00'),

(9, 'React - The Complete Guide (incl. Next.js, Redux)', 2,
 'https://www.udemy.com/course/react-the-complete-guide-incl-redux/',
 79.99, 4.6, '71h', 'Intermediate',
 'A comprehensive guide to building single-page applications with React, from components and props to hooks, context and state management with Redux. It also covers routing, data fetching, performance optimisation and server rendering with Next.js. Requires solid JavaScript basics and rewards learners with production-ready React skills.',
 '2025-07-08 09:00:00'),

(10, 'The Complete SQL Bootcamp: Go from Zero to Hero', 2,
 'https://www.udemy.com/course/the-complete-sql-bootcamp/',
 69.99, 4.7, '9h', 'Beginner',
 'Teaches relational database querying with SQL, starting from simple SELECT statements and filtering. Learners progress to aggregate functions, GROUP BY, JOINs, subqueries and creating their own tables and constraints. Practical exercises on realistic datasets build skills useful in development and data analysis roles.',
 '2025-08-19 09:00:00'),

(11, 'The Complete Full-Stack Web Development Bootcamp', 2,
 'https://www.udemy.com/course/the-complete-web-development-bootcamp/',
 79.99, 4.7, '61h', 'Beginner',
 'A full-stack bootcamp that takes learners from their first HTML page to complete web applications. It covers CSS, JavaScript, the DOM, Node.js with Express, REST APIs, databases, React and version control with Git. Dozens of guided projects make it a one-stop path into professional web development.',
 '2025-09-15 09:00:00'),

(12, 'The Complete Node.js Developer Course', 2,
 'https://www.udemy.com/course/the-complete-nodejs-developer-course-2/',
 49.99, 4.6, '35h', 'Intermediate',
 'Focuses on server-side JavaScript with Node.js, covering the module system, asynchronous programming, the file system and npm. Learners build REST APIs with Express, connect to a database, implement authentication and write automated tests. The course ends with deploying real applications to the cloud.',
 '2025-10-06 09:00:00'),

(13, 'PHP Fundamentals', 3,
 'https://www.pluralsight.com/courses/fundamentals-php',
 122.76, 4.5, '5h', 'Beginner',
 'An introduction to PHP as a server-side language for the web, covering syntax, variables, arrays, control flow and functions. Learners see how PHP processes forms and generates dynamic HTML responses. A solid starting point before moving on to databases and object-oriented PHP.',
 '2025-11-03 09:00:00'),

(14, 'Working with Databases in PHP', 3,
 'https://www.pluralsight.com/courses/working-databases-php',
 122.76, 4.4, '3h', 'Intermediate',
 'Demonstrates how PHP applications talk to relational databases such as MySQL using PDO. Topics include connections, prepared statements for SQL-injection protection, transactions and error handling. Learners finish able to build safe, data-driven PHP features on their own.',
 '2025-12-01 09:00:00'),

(15, 'Angular with TypeScript', 3,
 'https://www.pluralsight.com/courses/angular-typescript',
 122.76, 4.5, '4h', 'Intermediate',
 'Explains how TypeScript powers Angular applications through strong typing, classes, interfaces and decorators. Learners build components, services and dependency-injected logic while leaning on the compiler to catch errors early. Recommended for developers who know JavaScript and want structured, scalable front-ends.',
 '2026-01-12 09:00:00'),

(16, 'Using TypeScript with React', 3,
 'https://www.pluralsight.com/courses/using-typescript-react',
 122.76, 4.6, '3h', 'Intermediate',
 'Shows how to add static typing to React projects, including typed props, state, hooks, events and context. Learners refactor an existing React app to TypeScript and see how types improve refactoring and editor support. Aimed at React developers who want more reliable, self-documenting component code.',
 '2026-02-09 09:00:00'),

(17, 'Docker for Software Development: React Apps', 3,
 'https://www.pluralsight.com/courses/docker-software-development-react-apps',
 122.76, 4.3, '2h', 'Advanced',
 'Covers containerising React applications with Docker for consistent development and production environments. Topics include writing Dockerfiles, multi-stage builds, hot reloading inside containers and orchestrating services with Docker Compose. Best suited to developers already comfortable with React and the command line.',
 '2026-03-16 09:00:00'),

(18, 'Python Fundamentals', 3,
 'https://www.pluralsight.com/courses/python-fundamentals',
 122.76, 4.6, '5h', 'Beginner',
 'Introduces the Python language, covering its core data types, collections, functions, modules and exception handling. Learners also explore iteration, file I/O and the basics of object-oriented design in idiomatic Python. A strong foundation for automation, data science or backend development.',
 '2026-04-20 09:00:00'),

(19, 'Getting Started With PHP For Beginners', 2,
 'https://www.udemy.com/course/getting-started-with-php-for-beginners/',
 0.00, 4.7, '2h', 'Beginner',
 'A gentle first step into server-side programming with PHP for people who have never written backend code. It introduces the core syntax, variables, conditionals, loops and functions through short practical examples. Learners finish ready to build simple dynamic pages and move on to database work.',
 '2026-05-18 09:00:00'),

(20, 'PHP & MySQL Backend Tutorial for Beginners', 2,
 'https://www.udemy.com/course/php-mysql-tutorials/',
 0.00, 4.5, '3h', 'Beginner',
 'A beginner tutorial on building a database-driven backend with PHP and MySQL. It covers processing form input, connecting to a database and writing SQL queries to create, read, update and delete records. A practical starting point for anyone who wants to store and display data on a website.',
 '2026-06-22 09:00:00'),

(21, 'Python for Absolute Beginners – A Free 2-Hour Crash Course', 2,
 'https://www.udemy.com/course/python-for-absolute-beginners-a-free-2-hour-crash-course/',
 0.00, 4.2, '2h', 'Beginner',
 'A short crash course that introduces Python to people with no programming experience. It walks through variables, data types, conditions, loops and functions at a quick but approachable pace. A low-commitment way to try Python before choosing a longer backend or automation course.',
 '2026-07-27 09:00:00'),

(22, 'Getting Started with Node.js', 1,
 'https://www.coursera.org/learn/nodejs-introduction',
 0.00, 4.6, '10h', 'Beginner',
 'An introduction to running JavaScript on the server with Node.js. Learners explore modules, npm packages and asynchronous programming, then create a basic web server that responds to HTTP requests. Suited to people with a little JavaScript knowledge who want to begin backend development.',
 '2026-08-31 09:00:00');

-- ---------------------------------------------------------------------
-- Course <-> technology tags
--   1 PHP, 2 MySQL, 3 JavaScript, 4 TypeScript, 5 Python, 6 HTML/CSS,
--   7 React, 8 Angular, 9 Node.js, 10 Docker, 11 Git, 12 SQL
-- ---------------------------------------------------------------------
INSERT INTO course_technologies (course_id, technology_id) VALUES
    (1, 6), (1, 3),
    (2, 5), (2, 6),
    (3, 3), (3, 6),
    (4, 6), (4, 3),
    (5, 6), (5, 3),
    (6, 6), (6, 3),
    (7, 3),
    (8, 5), (8, 11),
    (9, 7), (9, 3),
    (10, 12),
    (11, 6), (11, 3), (11, 9), (11, 7), (11, 11),
    (12, 9), (12, 3),
    (13, 1),
    (14, 1), (14, 2),
    (15, 8), (15, 4),
    (16, 4), (16, 7),
    (17, 10), (17, 7),
    (18, 5),
    (19, 1),
    (20, 1), (20, 2), (20, 12),
    (21, 5),
    (22, 9), (22, 3);

-- ---------------------------------------------------------------------
-- Admin account (LOCAL DEVELOPMENT ONLY — change before any deployment)
--   username: admin
--   password: EduStack#Dev2026
--   hash generated with: password_hash('...', PASSWORD_BCRYPT, ['cost' => 12])
-- ---------------------------------------------------------------------
INSERT INTO admins (username, password_hash) VALUES
    ('admin', '$2y$12$xQKMb8U9kJ3aM1jTR61NZ.UL1SENB9XhYjlX0K3kZcTO0k6Jy1glu');
